<?php
declare(strict_types=1);

require_once __DIR__ . '/host.php';
require_once __DIR__ . '/payload.php';
require_once __DIR__ . '/sentence.php';
require_once __DIR__ . '/memory.php';

// CHIM serializes function arguments into SQL error traces.
function awwwHandle(#[SensitiveParameter] array $gameRequest, AwwwHost $host): ?array
{
    $type = $gameRequest[0] ?? null;
    if (!is_string($type) || strtolower(trim($type)) !== 'awww_scene') {
        return null;
    }

    try {
        $outcome = awwwSceneOutcome($gameRequest, $host);
    } catch (Throwable) {
        $outcome = awwwStop('internal_error');
    }

    try {
        $host->log($outcome['code']);
    } catch (Throwable) {
        // Diagnostics must not affect request handling.
    }
    return $outcome;
}

function awwwStop(string $code): array
{
    return ['action' => 'stop', 'text' => '', 'code' => $code];
}

function awwwSceneOutcome(#[SensitiveParameter] array $gameRequest, AwwwHost $host): array
{
    if (!$host->enabled()) {
        return awwwStop('disabled');
    }
    $text = $gameRequest[3] ?? null;
    $scene = is_string($text) ? awwwParseRequestText($text) : null;
    $gameTime = $gameRequest[2] ?? null;
    if ($scene === null || !is_string($gameTime) || !ctype_digit($gameTime)) {
        return awwwStop('bad_payload');
    }

    $gamets = (int) $gameTime;
    if ((string) $gamets !== (ltrim($gameTime, '0') ?: '0')) {
        return awwwStop('bad_payload');
    }

    $npc = $host->resolveNpc($scene['name']);
    if ($npc === null || !awwwFormIdMatches($scene['formid'], $npc['refid'])) {
        return awwwStop('unknown_actor');
    }

    $refid = awwwStableRefId($npc['refid']);
    $player = $host->playerName();
    $sentence = awwwBuildSentence($scene, $npc['name'], $player, $host->mentionKisses());
    if ($sentence['kind'] === 'nothing') {
        return awwwStop('accepted_nothing');
    }

    return $host->withNpcIntakeLock($npc['id'], static function () use ($host, $npc, $scene, $gamets, $player, $sentence, $refid): array {
        $stored = awwwMemoryClassify($host->readMemory($npc['id']), $gamets, $refid);
        if ($stored['state'] === 'duplicate') {
            return awwwStop('duplicate');
        }
        if (!$host->writeHistory($sentence['text'], $npc['name'], $player)) {
            return awwwStop('internal_error');
        }

        $now = $host->nowReal();
        $reply = awwwReplyWanted($scene, $sentence, $stored['memory'], $stored['state'], $host->repliesOn(), $now);
        $memory = awwwMemoryAdvance($stored['memory'], $scene['end'], awwwMoodKey($scene['mood']), $gamets, $now, $reply);
        if (!$host->writeMemory($npc['id'], $memory)) {
            return awwwStop('memory_write_failed');
        }
        if ($reply) {
            $directivePlayer = str_replace(':', '', $player);
            return [
                'action' => 'directive',
                'text' => "React briefly and in character to what $directivePlayer just did to you",
                'code' => 'accepted_reply',
            ];
        }
        return awwwStop($stored['state'] === 'malformed' ? 'bad_memory' : 'accepted_history');
    });
}
