<?php

namespace App\Session\Service;

use App\Session\Repository\SessionRepositoryInterface;
use App\Session\Entity\Session;
use App\Connection\ConnectionStorage;
use App\Core\Exception\DomainLogicalException;
use App\Core\Exception\InvalidDataException;
use App\Core\Exception\NotFoundException;
use DateTime;
use Ratchet\ConnectionInterface;

class SessionService implements SessionServiceInterface
{
    public function __construct(
        private SessionRepositoryInterface $sessionRepository,
        private ConnectionStorage $connectionStorage
    ) {
    }

    public function find(string $sessionId): ?Session
    {
        return $this->sessionRepository->find($sessionId);
    }

    public function createSession(string $processId, int $countOfConnections, ?string $sessionId = null, ?string $ownerToken = null): Session
    {
        $sessionId ??= uniqid(more_entropy: true);
        $session = new Session(
            $sessionId,
            $processId,
            null,
            null,
            $countOfConnections,
            [],
            $ownerToken,
        );
        $this->sessionRepository->create($session);

        return $session;
    }

    public function joinToSession(string $playerToken, string $sessionId, ?ConnectionInterface $conn = null): void
    {
        $session = $this->sessionRepository->find($sessionId);

        if (!$session) {
            throw new NotFoundException('Session not found.');
        }
        if ($session->getStartAt() !== null) {
            throw new DomainLogicalException('Session has already started.');
        }
        if (count($session->getConnections()) === $session->getCountOfConnections()) {
            throw new DomainLogicalException('Session is full.');
        }

        if ($this->sessionRepository->findByPlayerToken($playerToken)) {
            throw new DomainLogicalException('You already joined or created a session.');
        }

        if ($conn === null) {
            $conn = $this->connectionStorage->getByToken($playerToken);
        }

        $this->sessionRepository->add($sessionId, [$playerToken], $conn);

        if ($conn !== null) {
            $this->connectionStorage->add($sessionId, $conn);
        }
    }

    public function setStart(
        string $sessionId,
        ?DateTime $time = null,
        ?string $requestingPlayerToken = null,
    ): Session
    {
        /** @var Session $session */
        $session = $this->sessionRepository->find($sessionId);

        if (!$session) {
            throw new NotFoundException('Session not found');
        }

        if (empty($session->getConnections())) {
            throw new DomainLogicalException('Cannot start empty session');
        }

        if ($session->getStartAt() !== null) {
            throw new DomainLogicalException('Session has already started.');
        }

        if ($requestingPlayerToken !== null) {
            $ownerToken = $session->getOwnerToken() ?? array_key_first($session->getConnections());
            if (
                $requestingPlayerToken !== $ownerToken
                || !array_key_exists($requestingPlayerToken, $session->getConnections())
            ) {
                throw new DomainLogicalException('Only the game creator can start the match early.');
            }
        }

        $startAt = $time
            ? $this->validateFutureTime($time)
            : (new DateTime())->modify('+5 seconds');

        $session->setStartAt($startAt);
        $session->setManualStart($requestingPlayerToken !== null);
        $this->sessionRepository->save($session);

        return $session;
    }

    public function cancelStart(string $sessionId, string $playerToken): Session
    {
        $session = $this->sessionRepository->find($sessionId);
        if ($session === null) {
            throw new NotFoundException('Session not found.');
        }

        $startAt = $session->getStartAt();
        if (!$session->isManualStart() || $startAt === null || $startAt <= new DateTime()) {
            throw new DomainLogicalException('There is no cancellable countdown.');
        }

        $ownerToken = $session->getOwnerToken() ?? array_key_first($session->getConnections());
        if (
            $playerToken !== $ownerToken
            || !array_key_exists($playerToken, $session->getConnections())
        ) {
            throw new DomainLogicalException('Only the game creator can cancel the countdown.');
        }

        $session->setStartAt(null)->setManualStart(false);
        $this->sessionRepository->save($session);

        return $session;
    }

    private function validateFutureTime(DateTime $time): DateTime
    {
        if (new DateTime() >= $time) {
            throw new InvalidDataException(
                sprintf('Start time must be in future (%s)', $time->format('d.m.Y H:i:s'))
            );
        }
        return $time;
    }

    public function delete(string $sessionId): void
    {
        $this->sessionRepository->delete($sessionId);
    }

    public function findByConnection($conn): ?Session
    {
        $sessionId = $this->sessionRepository->findByConnection($conn);
        return is_null($sessionId)
            ? null
            : $this->sessionRepository->find($sessionId)
        ;
    }

    public function removeConnection(string $sessionId, ConnectionInterface $conn): void
    {
        $this->sessionRepository->removeConnection($sessionId, $conn);
    }

    public function findByPlayerToken(string $playerToken): ?string
    {
        $sessionId = $this->sessionRepository->findByPlayerToken($playerToken);
        return is_null($sessionId)
            ? null
            : $sessionId
        ;
    }

    public function existByPlayerToken(string $playerToken): bool
    {
        $sessionId = $this->sessionRepository->findByPlayerToken($playerToken);
        return !is_null($sessionId);
    }
}
