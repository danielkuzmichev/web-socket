<?php

namespace App\Application\Handler;

use App\Connection\ConnectionStorageInterface;
use App\Core\Dispatcher\WebSocketDispatcherInterface;
use App\Core\Event\EventInterface;
use App\Core\Handler\AbstractEventHandler;
use App\Application\Event\PlayerLeft;
use App\Game\Repository\GameRepositoryInterface;
use App\Session\Entity\Session;
use App\Session\Service\SessionServiceInterface;
use App\Session\Service\TimerService;
use App\SessionEventPlatform\Event\SessionDisconnected;

class OnSessionDisconnectedHandler extends AbstractEventHandler
{
    private const ADMIN_LEFT_MESSAGE = 'Админ покинул игру';

    public function __construct(
        private WebSocketDispatcherInterface $dispatcher,
        private SessionServiceInterface $sessionService,
        private GameRepositoryInterface $gameRepository,
        private ConnectionStorageInterface $connectionStorage,
        private TimerService $timerService,
    ) {
    }

    public function getEventClass(): string
    {
        return SessionDisconnected::class;
    }

    protected function process(EventInterface $event): void
    {
        /** @var SessionDisconnected $event */
        $session = $this->sessionService->find($event->getSessionId());

        if (
            $session !== null
            && $session->isOwnedBy($event->getPlayerToken())
            && $session->isInLobby()
        ) {
            $this->closeLobbyAfterOwnerLeft($session);

            return;
        }

        $this->dispatcher->dispatch(
            new PlayerLeft(
                $event->getSessionId(),
                $event->getGameId(),
                $event->getPlayerToken()
            )
        );
    }

    private function closeLobbyAfterOwnerLeft(Session $session): void
    {
        $sessionId = $session->getId();
        $this->gameRepository->delete($session->getProcessId());
        $this->connectionStorage->broadcastToSession($sessionId, [
            'type' => 'admin_left',
            'payload' => ['message' => self::ADMIN_LEFT_MESSAGE],
        ]);

        $connections = $this->connectionStorage->getConnections($sessionId);
        $this->timerService->cancelAll($sessionId);
        $this->sessionService->delete($sessionId);

        foreach ($connections as $connection) {
            $connection->close();
        }
    }
}
