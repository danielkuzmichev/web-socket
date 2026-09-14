<?php

namespace App\Application\Handler;

use App\Core\Event\EventInterface;
use App\Core\Handler\AbstractEventHandler;
use App\SessionEventPlatform\Event\FinishSession;
use App\Session\Service\SessionServiceInterface;
use App\Session\Service\TimerService;
use App\Connection\ConnectionStorage;

class FinishSessionHandler extends AbstractEventHandler
{
    public function __construct(
        private SessionServiceInterface $sessionService,
        private TimerService $timerService,
        private ConnectionStorage $connectionStorage
    ) {
    }

    public function getEventClass(): string
    {
        return FinishSession::class;
    }

    protected function process(EventInterface $event): void
    {
        /** @var FinishSession $event */
        $sessionId = $event->getSessionId();

        $this->sessionService->delete($sessionId);
        $this->timerService->cancelAll($sessionId);

        $this->connectionStorage->broadcastToSession($sessionId, [
            'type' => 'match_ended',
            'payload' => ['message' => 'Match ended!']
        ]);

        $this->connectionStorage->broadcastToSession($sessionId, [
            'type' => 'session_is_deleted',
            'payload' => ['message' => 'Session is deleted']
        ]);
    }
}
