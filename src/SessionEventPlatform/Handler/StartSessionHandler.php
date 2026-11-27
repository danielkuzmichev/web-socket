<?php

namespace App\SessionEventPlatform\Handler;

use App\Session\Service\SessionServiceInterface;
use App\Session\Service\TimerService;
use App\Core\Dispatcher\WebSocketDispatcherInterface;
use App\Core\Event\EventInterface;
use App\Core\Handler\AbstractEventHandler;
use App\Core\Exception\DomainLogicalException;
use App\Core\Exception\NotFoundException;
use App\Application\Event\SummaryResult;
use App\Game\Repository\GameRepositoryInterface;
use App\SessionEventPlatform\Event\SessionStarted;
use App\SessionEventPlatform\Event\StartSession;
use App\Session\Repository\SessionRepositoryInterface;
use App\Connection\ConnectionStorage;
use Ratchet\ConnectionInterface;
use React\EventLoop\Loop;

class StartSessionHandler extends AbstractEventHandler
{
    private const DELETE_DELAY = 2;

    public function __construct(
        private WebSocketDispatcherInterface $dispatcher,
        private ConnectionStorage $connectionStorage,
        private SessionServiceInterface $sessionService,
        private TimerService $timerService,
        private GameRepositoryInterface $gameRepository,
    ) {
    }

    public function getEventClass(): string
    {
        return StartSession::class;
    }

    public function process(EventInterface $event, ?ConnectionInterface $conn = null): void
    {
        /** @var StartSession $event */
        $session = $this->sessionService->find($event->getSessionId());
        if ($session === null) {
            throw new NotFoundException('Session not found.');
        }

        $requestingPlayerToken = $event->getPlayerToken();
        if ($requestingPlayerToken !== null && $requestingPlayerToken !== $session->getOwnerToken()) {
            throw new DomainLogicalException('Only the game creator can start the match early.');
        }

        $session = $this->sessionService->setStart($event->getSessionId());
        $startAt = $session->getStartAt();
        $delay = max(0, $startAt->getTimestamp() - time());

        // Отправляем обратный отсчёт всем игрокам
        $this->connectionStorage->broadcastToSession($event->getSessionId(), [
            'type' => 'countdown',
            'payload' => [
                'startAt' => $startAt,
                'remainingSeconds' => round($delay)
            ]
        ]);

        $this->timerService->add(
            $session->getId(),
            $delay,
            fn () => $this->startMatch($session->getId())
        );
    }

    private function startMatch(string $sessionId): void
    {
        $session = $this->sessionService->find($sessionId);
        if ($session === null) {
            $this->timerService->cancelAll($sessionId);
            return;
        }

        $game = $this->gameRepository->find($session->getProcessId());
        $matchDuration = $game?->getDurationSeconds() ?? 60;

        // Уведомляем всех, что матч начался
        $this->connectionStorage->broadcastToSession($sessionId, [
            'type' => 'match_started',
            'payload' => [
                'duration' => $matchDuration,
            ]
        ]);

        $this->dispatcher->dispatch(new SessionStarted($sessionId));

        $this->timerService->add(
            $sessionId,
            $matchDuration,
            fn () => $this->endMatch($sessionId)
        );
    }

    private function endMatch(string $sessionId): void
    {
        $session = $this->sessionService->find($sessionId);
        if ($session === null) {
            $this->timerService->cancelAll($sessionId);
            return;
        }

        // Уведомляем всех, что матч завершён
        $this->connectionStorage->broadcastToSession($sessionId, [
            'type' => 'match_ended',
            'payload' => ['message' => 'Match ended!']
        ]);

        // Отправляем запрос на подсчёт результатов
        $this->dispatcher->dispatch(new SummaryResult($sessionId));

        // Удаляем сессию после небольшой задержки (чтобы клиенты успели получить результаты)
        Loop::get()->addTimer(self::DELETE_DELAY, function () use ($sessionId) {
            $this->sessionService->delete($sessionId);

            foreach ($this->connectionStorage->getConnections($sessionId) as $connection) {
                $connection->close();
            }

            $this->connectionStorage->broadcastToSession($sessionId, [
                'type' => 'session_is_deleted',
                'payload' => ['message' => 'Session is deleted']
            ]);
        });
    }
}
