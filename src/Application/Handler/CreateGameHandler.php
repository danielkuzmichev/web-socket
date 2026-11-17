<?php

namespace App\Application\Handler;

use App\Core\Dispatcher\WebSocketDispatcherInterface;
use App\Core\Event\EventInterface;
use App\Core\Handler\AbstractEventHandler;
use App\Application\Event\CreateGame;
use App\Application\Event\CreatedGame;
use App\Game\Service\GameServiceInterface;
use App\Session\Service\SessionServiceInterface;
use App\Core\Exception\DuplicateException;

class CreateGameHandler extends AbstractEventHandler
{
    private const DEFAULT_DURATION_SECONDS = 60;

    public function __construct(
        private SessionServiceInterface $sessionService,
        private GameServiceInterface $gameService,
        private WebSocketDispatcherInterface $dispatcher
    ) {
    }

    public function getEventClass(): string
    {
        return CreateGame::class;
    }

    protected function process(EventInterface $event): void
    {
        /** @var CreateGame $event */
        if ($this->sessionService->existByPlayerToken($event->getPlayerToken())) {
            throw new DuplicateException('You already created or joined a session.');
        }

        $summaryType = $event->getSummaryType();
        $gameId = uniqid(more_entropy: true);
        $this->gameService->createGame(
            $gameId,
            $summaryType,
            $event->getCountOfConnections(),
            self::DEFAULT_DURATION_SECONDS,
        );
        $this->dispatcher->dispatch(new CreatedGame($gameId, $event->getCountOfConnections(), $event->getPlayerToken()));
    }
}
