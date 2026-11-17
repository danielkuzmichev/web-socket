<?php

namespace App\Game\Service\Scoring\Strategy;

use App\Game\Entity\Player;

class TotalScoreStrategy
{
    /**
     * @param Player[] $players
     */
    public static function calculate(array $players): array
    {
        $result = [];
        $scores = [];

        foreach ($players as $player) {
            $score = count($player->getWords());
            $id = $player->getId();

            $result[$id] = [
                'score' => $score,
                'place' => 0,
                'is_winner' => false
            ];

            $scores[$id] = $score;
        }

        arsort($scores);
        $result = [];

        $position = 1;
        foreach ($scores as $id => $score) {
            $result[$id] = [
                'score' => $score,
                'place' => $position,
                'is_winner' => $position === 1,
            ];

            $position++;
        }

        return $result;
    }
}
