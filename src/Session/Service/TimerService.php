<?php

namespace App\Session\Service;

use React\EventLoop\Loop;

class TimerService
{
    private array $timers = [];
    private array $namedTimers = [];

    public function add(
        string $sessionId,
        float $delay,
        callable $callback,
        bool $periodic = false
    ): void {
        $timer = $periodic
            ? Loop::get()->addPeriodicTimer($delay, $callback)
            : Loop::get()->addTimer($delay, $callback);

        $this->timers[$sessionId][] = $timer;
    }

    public function cancelAll(string $sessionId): void
    {
        foreach ($this->timers[$sessionId] ?? [] as $timer) {
            Loop::get()->cancelTimer($timer);
        }
        unset($this->timers[$sessionId]);

        foreach ($this->namedTimers[$sessionId] ?? [] as $timer) {
            Loop::get()->cancelTimer($timer);
        }
        unset($this->namedTimers[$sessionId]);
    }

    public function addNamed(string $sessionId, string $name, float $delay, callable $callback): void
    {
        $this->cancelNamed($sessionId, $name);

        $timer = null;
        $timer = Loop::get()->addTimer($delay, function () use ($sessionId, $name, $callback, &$timer): void {
            if (($this->namedTimers[$sessionId][$name] ?? null) === $timer) {
                unset($this->namedTimers[$sessionId][$name]);
            }
            $callback();
        });
        $this->namedTimers[$sessionId][$name] = $timer;
    }

    public function cancelNamed(string $sessionId, string $name): bool
    {
        if (!isset($this->namedTimers[$sessionId][$name])) {
            return false;
        }

        Loop::get()->cancelTimer($this->namedTimers[$sessionId][$name]);
        unset($this->namedTimers[$sessionId][$name]);
        if ($this->namedTimers[$sessionId] === []) {
            unset($this->namedTimers[$sessionId]);
        }

        return true;
    }

    public function cancelCurrent(string $sessionId): bool
    {
        if (empty($this->timers[$sessionId])) {
            return false;
        }

        $timer = array_pop($this->timers[$sessionId]);
        Loop::get()->cancelTimer($timer);
        return true;
    }
}
