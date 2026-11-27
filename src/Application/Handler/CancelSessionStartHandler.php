<?php

namespace App\Application\Handler;

use App\Connection\ConnectionStorageInterface;
use App\Core\Event\EventInterface;
use App\Core\Handler\AbstractEventHandler;
use App\Session\Service\SessionServiceInterface;
use App\Session\Service\TimerService;
use App\SessionEventPlatform\Event\CancelSessionStart;

class CancelSessionStartHandler extends AbstractEventHandler
{
    public function __construct(
        private SessionServiceInterface $sessionService,
        private TimerService $timerService,
        private ConnectionStorageInterface $connectionStorage,
    ) {
    }

    public function getEventClass(): string
    {
        return CancelSessionStart::class;
    }

    protected function process(EventInterface $event): void
    {
        /** @var CancelSessionStart $event */
        $session = $this->sessionService->cancelStart(
            $event->getSessionId(),
            $event->getPlayerToken(),
        );

        $this->timerService->cancelNamed($session->getId(), 'start-countdown');
        $this->connectionStorage->broadcastToSession($session->getId(), [
            'type' => 'countdown_cancelled',
            'payload' => ['message' => 'Game start was cancelled by the creator.'],
        ]);
    }
}