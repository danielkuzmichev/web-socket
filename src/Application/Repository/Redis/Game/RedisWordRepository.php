<?php

namespace App\Application\Repository\Redis\Game;

use App\Game\Enum\Language;
use App\Game\Repository\WordRepositoryInterface;
use App\Redis\RedisClient;
use App\Redis\RedisRepository;

class RedisWordRepository extends RedisRepository implements WordRepositoryInterface
{
    public function __construct(private RedisClient $redis, int $dbIndex = 0)
    {
        parent::__construct($redis, $dbIndex);
    }

    public function exists(string $word, Language $language): bool
    {
        $normalized = mb_strtolower($word);
        $firstLetter = mb_substr($normalized, 0, 1);

        return $this->redis->exists($language->dictionaryKey($firstLetter), $normalized);
    }

    public function getRandomSessionWord(Language $language): string
    {
        $word = $this->redis->getClient()->srandmember($language->dictionaryKey('long'));

        return is_string($word) ? $word : '';
    }
}
