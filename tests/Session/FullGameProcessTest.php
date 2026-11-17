<?php

namespace Tests\Session;

use Tests\BaseWebSocketTestCase;
use WebSocketClientDecorator;
use ReflectionClass;

class FullGameProcessTest extends BaseWebSocketTestCase
{
    public function testStartSessionUsesConfiguredGameDuration(): void
    {
        $session = new \App\Session\Entity\Session(
            'session-1',
            'game-1',
            new \DateTime('now'),
            null,
            2,
            []
        );

        $sessionService = $this->createMock(\App\Session\Service\SessionServiceInterface::class);
        $sessionService->method('setStart')->with('session-1')->willReturn($session);
        $sessionService->method('find')->with('session-1')->willReturn($session);

        $game = new \App\Game\Entity\Game('game-1', 'кошка', 'total_score', 2, 90, []);
        $gameRepository = $this->createMock(\App\Game\Repository\GameRepositoryInterface::class);
        $gameRepository->method('find')->with('game-1')->willReturn($game);

        $dispatcher = $this->createMock(\App\Core\Dispatcher\WebSocketDispatcherInterface::class);
        $messages = [];
        $connectionStorage = new class($messages) extends \App\Connection\ConnectionStorage {
            /** @var array<int, array<string, mixed>> */
            private $messages;

            public function __construct(array &$messages)
            {
                $this->messages = &$messages;
            }

            public function broadcastToSession(string $sessionId, array $message): void
            {
                $this->messages[] = ['sessionId' => $sessionId, 'message' => $message];
            }
        };

        $timers = [];
        $timerService = $this->createMock(\App\Session\Service\TimerService::class);
        $timerService->method('add')->willReturnCallback(function (string $sessionId, float $delay, callable $callback, bool $periodic = false) use (&$timers) {
            $timers[] = ['sessionId' => $sessionId, 'delay' => $delay, 'callback' => $callback, 'periodic' => $periodic];
        });

        $handler = new \App\SessionEventPlatform\Handler\StartSessionHandler(
            $dispatcher,
            $connectionStorage,
            $sessionService,
            $timerService,
            $gameRepository
        );

        $handler->handle(new \App\SessionEventPlatform\Event\StartSession('session-1'));

        $this->assertNotEmpty($timers);

        $startCallback = $timers[0]['callback'];
        $startCallback();

        $this->assertNotEmpty($messages);

        $startedMessage = null;
        foreach ($messages as $message) {
            if (($message['message']['type'] ?? null) === 'match_started') {
                $startedMessage = $message;
                break;
            }
        }

        $this->assertNotNull($startedMessage);
        $this->assertSame(90, $startedMessage['message']['payload']['duration']);
    }

    public function testFullGameProcess()
    {
        // 1. Первый игрок создает игру
        $player1Token = 'player1';
        $player2Token = 'player2';
        $summaryType = 'total_score';

        $client1 = $this->getClient();
        $client2 = $this->getClient();

        $createGameMsg = [
            'type' => 'create_game',
            'payload' => [
                'summaryType' => $summaryType,
                'playerToken' => $player1Token,
            ]
        ];
        $response1 = $client1->sendWebSocketMessage($createGameMsg);

        $sessionCreated = $response1[0];
        $this->assertEquals('session_created', $sessionCreated['type']);
        $sessionId = $sessionCreated['payload']['sessionId'];

        // 2. Второй игрок присоединяется
        $joinMsg = [
            'type' => 'join_session',
            'payload' => [
                'sessionId' => $sessionId,
                'playerToken' => $player2Token,
            ]
        ];
        $response2 = $client2->sendWebSocketMessage($joinMsg);
        $this->assertEquals('session_joined', $response2[0]['type']);

        // 3. Ждем 6 секунд (имитация ожидания начала игры)
        sleep(6);
        $messages = $client2->receive();
        $this->assertGreaterThanOrEqual(2, count($messages));
        $gameWordMsg = null;
        foreach ($messages as $message) {
            if (
                ($message['type'] ?? null) === 'match_started'
                && isset($message['payload']['target_word'])
            ) {
                $gameWordMsg = $message;
                break;
            }
        }

        $this->assertNotNull($gameWordMsg, 'Message match_started must be present');
        $this->assertArrayHasKey('payload', $gameWordMsg);
        $this->assertArrayHasKey('target_word', $gameWordMsg['payload']);

        $originalWord = $gameWordMsg['payload']['target_word'];

        // 4. Подменяем слово в объекте игры через сеттер

        $sessionRepository = $this->getFromContainer(\App\Session\Repository\SessionRepositoryInterface::class);

        $session = $sessionRepository->find($sessionId);

        $gameId = $session->getProcessId();

        $gameRepository = $this->getFromContainer(\App\Game\Repository\GameRepositoryInterface::class);

        $game = $gameRepository->find($gameId);
        $reflection = new \ReflectionClass($game);
        $wordProp = $reflection->getProperty('word');
        $wordProp->setAccessible(true);
        $wordProp->setValue($game, 'пароход');

        //$game->setWord('пароход');
        $gameRepository->save($game);

        // 5. Второй игрок отправляет слово
        $sendWordMsg = [
            'type' => 'send_word',
            'payload' => [
                'word' => 'ход',
                'playerToken' => $player2Token,
                'sessionId' => $sessionId,
            ]
        ];
        $wordResponses = $client2->sendWebSocketMessage($sendWordMsg);

        // 6. Ждем завершения матча (15 секунд)
        sleep(15);
        $finalMessages = $client2->receive();

        $found = false;
        foreach ($finalMessages as $msg) {
            if (
                isset($msg['type']) && $msg['type'] === 'summarize_results' &&
                isset($msg['payload']['results']) && $msg['payload']['results'] === true
            ) {
                $found = true;
                break;
            }
        }
        $this->assertTrue($found, 'Second player must win');
    }
}
