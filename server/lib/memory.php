<?php
declare(strict_types=1);

require_once __DIR__ . '/payload.php';
require_once __DIR__ . '/sentence.php';

function awwwMemoryClassify(mixed $stored, int $gamets, string $refid): array
{
    $empty = [
        'v' => 2, 'refid' => $refid, 'scenes' => 0, 'last_end' => '', 'last_mood' => '',
        'last_gamets' => 0, 'last_real' => 0, 'last_reply_real' => 0,
    ];
    if ($stored === null) {
        return ['state' => 'first', 'memory' => $empty];
    }
    if (!is_array($stored) || !in_array($stored['v'] ?? null, [1, 2], true) ||
        !is_int($stored['scenes'] ?? null) || $stored['scenes'] < 0 ||
        !in_array($stored['last_end'] ?? null, $stored['scenes'] === 0 ? [''] : ['left', 'enough', 'fight'], true) ||
        !is_string($stored['last_mood'] ?? null) || $stored['last_mood'] !== awwwMoodKey($stored['last_mood']) ||
        !is_int($stored['last_gamets'] ?? null) || $stored['last_gamets'] < 0 ||
        !is_int($stored['last_real'] ?? null) || $stored['last_real'] < 0 ||
        !is_int($stored['last_reply_real'] ?? null) || $stored['last_reply_real'] < 0 ||
        $stored['last_reply_real'] > $stored['last_real']) {
        return ['state' => 'malformed', 'memory' => $empty];
    }

    // Legacy memory did not record which actor was touched.
    if ($stored['v'] === 1) {
        return ['state' => 'reset', 'memory' => $empty];
    }
    $storedRefid = $stored['refid'] ?? null;
    if (!is_string($storedRefid) || awwwStableRefId($storedRefid) !== $storedRefid) {
        return ['state' => 'malformed', 'memory' => $empty];
    }
    if ($storedRefid !== $refid) {
        return ['state' => 'reset', 'memory' => $empty];
    }

    $stored = array_intersect_key($stored, $empty);
    if ($stored['scenes'] === 0) {
        return ['state' => $stored == $empty ? 'first' : 'malformed', 'memory' => $empty];
    }
    return match ($stored['last_gamets'] <=> $gamets) {
        0 => ['state' => 'duplicate', 'memory' => $stored],
        1 => ['state' => 'reset', 'memory' => $empty],
        default => ['state' => 'ok', 'memory' => $stored],
    };
}

function awwwMemoryAdvance(
    array $memory,
    string $end,
    string $moodKey,
    int $gamets,
    int $nowReal,
    bool $replying
): array {
    if ($memory['scenes'] < PHP_INT_MAX) {
        $memory['scenes']++;
    }
    $memory['last_end'] = $end;
    $memory['last_mood'] = $moodKey;
    $memory['last_gamets'] = $gamets;
    $memory['last_real'] = $nowReal;
    if ($replying) {
        $memory['last_reply_real'] = $nowReal;
    }
    return $memory;
}

function awwwReplyWanted(array $parsed, array $sentence, array $memory, string $state, bool $repliesOn, int $nowReal): bool
{
    if (!$repliesOn || $state === 'malformed' || $parsed['path'] !== 'request' ||
        $sentence['kind'] !== 'full' || !in_array($parsed['end'], ['left', 'enough'], true)) {
        return false;
    }

    $counts = $parsed['counts'];
    $patOnly = $counts['gentle'] + $counts['rough'] > 0 && empty($sentence['hasAction']);
    if ($patOnly && $parsed['seconds'] < 2 && $parsed['end'] !== 'enough') {
        return false;
    }

    return $memory['last_reply_real'] === 0 || $nowReal - $memory['last_reply_real'] >= 90;
}
