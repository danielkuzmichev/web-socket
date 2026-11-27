<?php

namespace App\SessionEventPlatform\Event;

use App\Core\Attribute\Event;
use App\Core\Event\EventInterface;

#[Event('start_session')]
class StartSession implements EventInterface
{
    public function __construct(
        private string $sessionId,
        private ?string $playerToken = null,
    )
    {
    }

    public function getSessionId(): string
    {
        return $this->sessionId;
    }

    public function getPlayerToken(): ?string
    {
        return $this->playerToken;
    }
}
