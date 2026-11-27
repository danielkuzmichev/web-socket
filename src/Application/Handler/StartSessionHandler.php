<?php

namespace App\Application\Handler;

use App\Session\Service\SessionServiceInterface;
use App\Session\Service\TimerService;
use App\Core\Dispatcher\WebSocketDispatcherInterface;
use App\Core\Event\EventInterface;
use App\Core\Handler\AbstractEventHandler;
use App\Application\Event\SummaryResult;
use App\Game\Repository\GameRepositoryInterface;
use App\SessionEventPlatform\Event\SessionStarted;
use App\SessionEventPlatform\Event\StartSession;
use App\Connection\ConnectionStorage;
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

    protected function process(EventInterface $event): void
    {
        /** @var StartSession $event */
        $session = $this->sessionService->setStart(
            $event->getSessionId(),
            requestingPlayerToken: $event->getPlayerToken(),
        );
        $startAt = $session->getStartAt();
        $delay = max(0, $startAt->getTimestamp() - time());

        $this->connectionStorage->broadcastToSession($event->getSessionId(), [
            'type' => 'countdown',
            'payload' => [
                'startAt' => $startAt,
                'remainingSeconds' => round($delay),
                'canCancel' => $session->isManualStart(),
            ]
        ]);

        $this->timerService->addNamed(
            $session->getId(),
            'start-countdown',
            $delay,
            fn () => $this->startMatch($session->getId())
        );
    }

    private function startMatch(string $sessionId): void
    {
        $session = $this->sessionService->find($sessionId);
        if ($session === null || $session->getStartAt() === null) {
            $this->timerService->cancelAll($sessionId);
            return;
        }

        $game = $this->gameRepository->find($session->getProcessId());
        $matchDuration = $game?->getDurationSeconds() ?? 60;

        $this->connectionStorage->broadcastToSession($sessionId, [
            'type' => 'match_started',
            'payload' => [
                'duration' => $matchDuration,
            ]
        ]);

        $this->dispatcher->dispatch(new SessionStarted($sessionId));

        $this->timerService->addNamed(
            $sessionId,
            'match-duration',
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

        $this->connectionStorage->broadcastToSession($sessionId, [
            'type' => 'match_ended',
            'payload' => ['message' => 'Match ended!']
        ]);

        $this->dispatcher->dispatch(new SummaryResult($sessionId));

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
