<?php

require __DIR__ . '/../vendor/autoload.php';

use Predis\Client;

if (in_array('--help', $argv, true) || in_array('-h', $argv, true)) {
    echo "Usage: php bin/clear-sessions.php --force\n";
    echo "Deletes game, session, and connection-mapping keys from Redis database 0.\n";
    exit(0);
}

if (!in_array('--force', $argv, true)) {
    fwrite(STDERR, "This removes all games and active sessions. Run with --force to continue.\n");
    fwrite(STDERR, "Usage: php bin/clear-sessions.php --force\n");
    exit(2);
}

$redis = new Client([
    'host' => getenv('REDIS_HOST') ?: 'redis',
    'port' => (int) (getenv('REDIS_PORT') ?: 6379),
    'database' => 0,
]);

$keys = [];
foreach (['game_session:*', 'session:*', 'connection_to_session:*', 'connection_resource_to_token:*'] as $pattern) {
    $keys = array_merge($keys, $redis->keys($pattern));
}

$keys = array_values(array_unique($keys));
foreach (array_chunk($keys, 500) as $batch) {
    $redis->del($batch);
}

printf("Removed %d game, session, and connection keys from Redis database 0.\n", count($keys));