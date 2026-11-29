<?php

namespace App;

use App\Core\Dispatcher\WebSocketDispatcherInterface;
use App\SessionEventPlatform\Event\SessionDisconnected;
use Ratchet\ConnectionInterface;
use App\Session\Service\SessionServiceInterface;
use App\Connection\ConnectionStorage;
use App\Core\Exception\ReturnableException;
use Psr\Log\LoggerInterface;
use Ratchet\WebSocket\MessageComponentInterface;

class GameServer implements MessageComponentInterface
{
    private const LOG_NEW_CONNECTION = 'New WebSocket connection';
    private const LOG_INCOMING_MESSAGE = 'Incoming WebSocket message';
    private const LOG_INVALID_MESSAGE = 'Invalid WebSocket message format';
    private const LOG_MESSAGE_HANDLING_FAILED = 'Failed to handle WebSocket message';
    private const LOG_CONNECTION_CLOSED = 'WebSocket connection closed';
    private const MESSAGE_INVALID_FORMAT = 'Invalid message format';
    private const MESSAGE_PLAYER_LEFT = 'Another player left the session.';
    private const OUTPUT_ERROR_PREFIX = 'Error: ';

    public function __construct(
        private WebSocketDispatcherInterface $dispatcher,
        private ConnectionStorage $connectionStorage,
        private SessionServiceInterface $sessionService,
        private LoggerInterface $logger,
        private LoggerInterface $eventLogger,
    ) {
    }

    public function onOpen(ConnectionInterface $conn)
    {
        $this->eventLogger->info(self::LOG_NEW_CONNECTION, ['id' => $conn->resourceId]);
        $this->connectionStorage->addConnection($conn);
    }

    public function onMessage(ConnectionInterface $from, $msg)
    {
        $data = json_decode($msg, true);
        $payload = is_array($data['payload'] ?? null) ? $data['payload'] : [];
        $loggedPayload = $payload;
        unset($loggedPayload['playerToken']);

        $this->eventLogger->info(self::LOG_INCOMING_MESSAGE, [
            'connectionId' => $from->resourceId,
            'type' => $data['type'] ?? null,
            'payload' => $loggedPayload,
        ]);

        if ($data && isset($data['payload']['playerToken'])) {
            $playerToken = $data['payload']['playerToken'];
            $this->connectionStorage->bindToken($playerToken, $from);
            try {
                $this->dispatcher->dispatchFromArray($data);
            } catch (\Throwable $e) {
                $this->logger->error(self::LOG_MESSAGE_HANDLING_FAILED, [
                    'connectionId' => $from->resourceId,
                    'type' => $data['type'] ?? null,
                    'payload' => $loggedPayload,
                    'exception' => $e::class,
                    'message' => $e->getMessage(),
                ]);
                throw $e;
            }
        } else {
            $this->logger->warning(self::LOG_INVALID_MESSAGE, [
                'connectionId' => $from->resourceId,
                'messageLength' => strlen((string) $msg),
            ]);
            $from->send(json_encode([
                'type' => 'error',
                'payload' => ['message' => self::MESSAGE_INVALID_FORMAT]
            ]));
        }
    }

    public function onClose(ConnectionInterface $conn): void
    {
        $this->eventLogger->info(self::LOG_CONNECTION_CLOSED, ['id' => $conn->resourceId]);
        $session = $this->sessionService->findByConnection($conn);
        $playerToken = $this->connectionStorage->getTokenByConnection($conn);
        $ownerLeftLobby = $session !== null
            && $playerToken !== null
            && $session->isOwnedBy($playerToken)
            && $session->isInLobby();
        $this->connectionStorage->remove($conn);
        $sessionId = $session?->getId();
        if ($sessionId !== null) {
            $this->sessionService->removeConnection($sessionId, $conn);

            $sessionConns = $this->connectionStorage->getConnections($sessionId);
            
            if ($playerToken !== null) {
                $event = new SessionDisconnected($sessionId, $session->getProcessId(), $playerToken);

                $this->dispatcher->dispatch($event);

                // Остальных уже выкинули с сообщением, что админ покинул лобби.
                if (!$ownerLeftLobby && !empty($sessionConns)) {
                    foreach ($sessionConns as $playerConn) {
                        $playerConn->send(json_encode([
                            'type' => 'player_left',
                            'payload' => [
                                'message' => self::MESSAGE_PLAYER_LEFT,
                                'sessionId' => $sessionId,
                                'departedPlayer' => $playerToken,
                            ]
                        ]));
                    }
                }
            }
        }
    }

    public function onError(ConnectionInterface $conn, \Exception $e)
    {
        $this->logger->error(
            $e->getMessage(),
            [
                'file' => "{$e->getFile()}:{$e->getLine()}",
                'trace' => $e->getTrace(),
            ]
        );
        echo self::OUTPUT_ERROR_PREFIX . $e->getMessage() . "\n";
        $conn->send(json_encode([
            'type' => 'error',
            'payload' => ['message' => $e->getMessage(), 'code' => $e->getCode()]
        ]));
        if (!$e instanceof ReturnableException) {
            $conn->close();
        }
    }
}
