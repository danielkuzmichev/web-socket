<?php

namespace App\Application\Handler;

use App\Core\Dispatcher\WebSocketDispatcherInterface;
use App\Core\Event\EventInterface;
use App\Core\Handler\AbstractEventHandler;
use App\Application\Event\GameSummaryReady;
use App\Application\Event\SummaryResult;
use App\Game\Repository\GameRepositoryInterface;
use App\Game\Service\Scoring\SummaryService;
use App\Redis\RedisClientInterface;
use App\Session\Repository\SessionRepositoryInterface;

class SummaryResultHandler extends AbstractEventHandler
{
    public function __construct(
        private SessionRepositoryInterface $sessionRepository,
        private GameRepositoryInterface $gameRepository,
        private SummaryService $summaryService,
        private WebSocketDispatcherInterface $dispatcher,
        private ?RedisClientInterface $redis = null,
    ) {
    }

    public function getEventClass(): string
    {
        return SummaryResult::class;
    }

    public function process(EventInterface $event): void
    {
        /** @var SummaryResult $event */
        $sessionId = $event->getSessionId();
        $session = $this->sessionRepository->find($sessionId);
        $game = $this->gameRepository->find($session->getProcessId());
        $summary = $this->summaryService->summarize($game);

        foreach ($game->getPlayers() as $player) {
            if (isset($summary[$player->getId()])) {
                $summary[$player->getId()]['nickname'] = $player->getNickname();
            }
        }

        if ($this->redis !== null) {
            $this->redis->set("game_result:{$game->getId()}", json_encode($summary, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        }

        $this->gameRepository->delete($game->getId());
        $this->dispatcher->dispatch(new GameSummaryReady($sessionId, $summary));
    }
}
