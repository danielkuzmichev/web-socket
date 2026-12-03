<?php

require __DIR__ . '/../vendor/autoload.php';

use App\Game\Enum\Language;
use Predis\Client;

function showProgress($current, $total, $startTime)
{
    static $spinner = ['⠏', '⠛', '⠹', '⠼', '⠶', '⠧'];
    static $spinnerPos = 0;

    $percent = ($total > 0) ? round(($current / $total) * 100) : 0;
    $elapsed = time() - $startTime;

    // Форматируем прогресс-бар
    $progressBar = str_repeat('=', (int)($percent / 2)) . '>';
    $progressBar = str_pad($progressBar, 50, ' ', STR_PAD_RIGHT);

    echo sprintf(
        "%s [%s] %d/%d (%d%%) %ds\r",
        $spinner[$spinnerPos % count($spinner)],
        $progressBar,
        $current,
        $total,
        $percent,
        $elapsed
    );

    $spinnerPos++;
}

$redis = new Client([
    'host' => 'redis',
    'port' => 6379,
]);

$redis->select(1);

// Пути к файлам словарей. Для языка без файла оставьте null.
$dictionaryFiles = [
    Language::RUSSIAN->value => __DIR__ . '/../data/russian_nouns.txt',
    Language::ENGLISH->value => __DIR__ . '/../data/english_nouns.txt',
    Language::TURKISH->value => __DIR__ . '/../data/turkish_nouns.txt',
];

$oldDictionaryKeys = $redis->keys('words:*');
if (is_array($oldDictionaryKeys) && $oldDictionaryKeys !== []) {
    $redis->del($oldDictionaryKeys);
    echo 'Удалены старые данные словарей: ' . count($oldDictionaryKeys) . " ключей.\n";
}

foreach ($dictionaryFiles as $languageValue => $file) {
    $language = Language::from($languageValue);
    if (!is_string($file) || $file === '') {
        echo "Пропуск {$language->value}: путь к словарю не указан.\n";
        continue;
    }

    importDictionary($redis, $language, $file);
}

function importDictionary(Client $redis, Language $language, string $file): void
{
    if (!is_file($file)) {
        echo "Пропуск {$language->value}: файл не найден ($file).\n";
        return;
    }

    $totalLines = count(file($file));
    $processed = 0;
    $startTime = time();

    echo "Начало импорта ({$language->value})...\n";

    $handle = fopen($file, 'r');
    if (!$handle) {
        echo "Не удалось открыть файл $file.\n";
        return;
    }

    while (($word = fgets($handle)) !== false) {
        $word = trim(mb_strtolower($word));
        if ($word === '') {
            continue;
        }

        $firstLetter = mb_substr($word, 0, 1);
        $redis->sadd($language->dictionaryKey($firstLetter), $word);

        if (mb_strlen($word) > 13) {
            $redis->sadd($language->dictionaryKey('long'), $word);
        }

        $processed++;
        if ($processed % 100 === 0) {
            showProgress($processed, $totalLines, $startTime);
        }
    }

    fclose($handle);

    showProgress($processed, $totalLines, $startTime);
    echo "\nИмпорт {$language->value} завершён. Обработано слов: $processed\n";
}
