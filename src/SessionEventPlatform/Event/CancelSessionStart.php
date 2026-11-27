<?php

namespace App\SessionEventPlatform\Event;

use App\Core\Attribute\Event;
use App\Core\Event\EventInterface;

#[Event('cancel_session_start')]
class CancelSessionStart implements EventInterface
{
    public function __construct(
        private string $sessionId,
        private string $playerToken,
    ) {
    }

    public function getSessionId(): string
    {
        return $this->sessionId;
    }

    public function getPlayerToken(): string
    {
        return $this->playerToken;
    }
}