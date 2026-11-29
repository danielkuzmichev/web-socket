<?php

namespace App\Game\Service;

use App\Core\Exception\DomainLogicalException;
use App\Game\Entity\Game;
use App\Game\Enum\Language;
use App\Game\Repository\GameRepositoryInterface;
use App\Game\Repository\WordRepositoryInterface;

class GameService implements GameServiceInterface
{
    public function __construct(
        private GameRepositoryInterface $gameRepository,
        private WordRepositoryInterface $wordRepository,
    ) {
    }

    public function createGame(string $id, string $summaryType, int $maxPlayers, int $durationSeconds, string $language = 'ru'): Game
    {
        $selectedLanguage = Language::from($language);
        $sessionWord = $this->wordRepository->getRandomSessionWord($selectedLanguage);
        if ($sessionWord === '') {
            throw new DomainLogicalException('Word dictionary for this language is empty.');
        }

        $game = new Game(
            $id,
            $sessionWord,
            $summaryType,
            $maxPlayers,
            $durationSeconds,
            [],
            $selectedLanguage,
        );
        $this->gameRepository->save($game);

        return $game;
    }
}