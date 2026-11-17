<?php

namespace Tests\Game;

use App\Game\Entity\Player;
use App\Game\Service\Scoring\Strategy\TotalScoreStrategy;
use PHPUnit\Framework\TestCase;

class ScoringSummaryTest extends TestCase
{
    public function testOnlyOnePlayerCanBeWinnerWhenScoresTie(): void
    {
        $players = [
            'player_1' => new Player('player_1', ['cat', 'dog']),
            'player_2' => new Player('player_2', ['bird', 'fish']),
        ];

        $summary = TotalScoreStrategy::calculate($players);

        $this->assertSame(2, $summary['player_1']['score']);
        $this->assertSame(2, $summary['player_2']['score']);
        $this->assertSame(1, $summary['player_1']['place']);
        $this->assertSame(2, $summary['player_2']['place']);
        $this->assertTrue($summary['player_1']['is_winner']);
        $this->assertFalse($summary['player_2']['is_winner']);
    }
}
