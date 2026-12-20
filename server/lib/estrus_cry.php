<?php
declare(strict_types=1);

require_once __DIR__ . '/estrus.php';
require_once __DIR__ . '/estrus_voice.php';

const AWWW_ESTRUS_CRY_EVENT = 'ext_awww_estrus_cry';
const AWWW_ESTRUS_CRY_SAMPLE_WAIT_MS = 600;
const AWWW_ESTRUS_CRY_MAX_AGE_SECONDS = 15;
const AWWW_ESTRUS_CRY_MAX_CLAIMS = 64;
// Both CHIM natives stamp their packets with the same nanosecond clock.
const AWWW_ESTRUS_CRY_SAMPLE_SKEW_NS = 3_000_000_000;

// A read-only lock on this shared file signals a cry from ingress through
// delivery, including its wait for MAIN. Multiple cries can wait together.
// A failed signal must never reject an actual cry.
function awwwEstrusSignalCry(): void
{
    $handle = @fopen(__FILE__, 'rb');
    if ($handle && @flock($handle, LOCK_SH)) {
        $GLOBALS['awww_estrus_cry_signal'] = $handle;
    }
}

function awwwEstrusCryIdle(): bool
{
    $handle = @fopen(__FILE__, 'rb');
    if (!$handle) {
        return false;
    }
    $idle = @flock($handle, LOCK_EX | LOCK_NB);
    fclose($handle);
    return $idle;
}

function awwwEstrusCryParse(#[SensitiveParameter] array $request): ?array
{
    $payload = $request[3] ?? null;
    if (!is_string($payload) || strlen($payload) > 1024) {
        return null;
    }

    // CHIM may prefix the game payload with its location and the player's routing name.
    $body = preg_replace('/\A\(Context[^)]*\)\s*[^:]+:/u', '', trim($payload), 1);
    if ($body === null) {
        return null;
    }
    $npcEvent = ($request[0] ?? null) === 'ext_nsfw_npc_orgasm';
    $parts = explode($npcEvent ? '^' : '/', trim($body));
    $scene = awwwEstrusScene(trim($parts[$npcEvent ? 2 : 1] ?? ''));
    return $scene === null ? null : ['name' => trim($parts[0]), 'set' => $scene[0]];
}

function awwwEstrusCrySnapshot(array $npc, array $scope, string $name): ?array
{
    if (($npc['npc_name'] ?? null) !== $name || !is_string($npc['refid'] ?? null)) {
        return null;
    }
    $ref = awwwEstrusRef($npc['refid']);
    $state = awwwEstrusDecodeState($npc['state']);
    $npcId = (int) $npc['id'];
    $actorId = str_starts_with($ref ?? '', 'FF') ?
        awwwActorBound(awwwActorState($npc['identity'] ?? null), $scope, $npcId) : null;
    if (($state['actor_id'] ?? null) !== $actorId) {
        return null;
    }
    // A queued cry has its own freshness check at arrival. It can still be delivered after End.
    $view = awwwEstrusPromptSnapshot($state, $scope, time(), PHP_INT_MAX, PHP_INT_MAX, $npc['refid'], $actorId);
    if ($view === null || ($view['encounter']['load'] ?? null) !== $scope['load']) {
        return null;
    }
    return $view + ['state' => $state, 'key' => [$npcId, $view['ref'], $view['encounter']['id'], $actorId]];
}

function awwwEstrusCryWasClaimed(array $encounter, int $count): bool
{
    // Old snapshots kept only the highest claimed count.
    $floor = $encounter['cry_floor'] ?? $encounter['cry_count'] ?? 0;
    return $count <= $floor || in_array($count, $encounter['cry_claims'] ?? [], true);
}

function awwwEstrusCryBeforeClose(array $encounter, int $stamp): bool
{
    $end = $encounter['ended_ts'] ?? null;
    // The engine dispatches the orgasm and end callbacks independently.
    return is_int($end) && $stamp - $end <= AWWW_ESTRUS_CRY_SAMPLE_SKEW_NS;
}

function awwwEstrusPrepareCry(
    object $db,
    array $request,
    #[SensitiveParameter] array $event,
    mixed $profile
): ?array {
    $receivedAt = $_SERVER['REQUEST_TIME'] ?? time();
    $stamp = awwwEstrusTimestamp($request[1] ?? null, 1);
    $name = $event['name'] ?? null;
    if ($stamp === null || awwwEstrusTimestamp($request[2] ?? null, 5) === null ||
        !awwwEstrusName($name) || $profile !== md5($name)) {
        return null;
    }
    $scope = awwwEstrusCurrentScope($db, $request[1]);
    if ($scope === null) {
        return null;
    }

    $cancelRetried = false;
    $deadline = hrtime(true) + AWWW_ESTRUS_CRY_SAMPLE_WAIT_MS * 1_000_000;
    do {
        $npc = awwwEstrusNpc($db, $name);
        $view = awwwEstrusCrySnapshot($npc, $scope, $name);
        if ($view !== null) {
            $encounter = $view['encounter'];
            if (($encounter['set'] ?? null) !== $event['set'] || !is_int($encounter['started_ts'] ?? null) ||
                $encounter['started_ts'] > $stamp ||
                (!$view['active'] && !awwwEstrusCryBeforeClose($encounter, $stamp))) {
                return null;
            }
            $count = $encounter['count'] ?? 0;
            $countStamp = $encounter['count_ts'] ?? 0;
            $gap = abs($countStamp - $stamp);
            $previousStamp = $encounter['previous_count_ts'] ?? null;
            if ($countStamp - $stamp > AWWW_ESTRUS_CRY_SAMPLE_SKEW_NS ||
                (is_int($previousStamp) && abs($previousStamp - $stamp) <= $gap)) {
                return null;
            }
            $countAt = $encounter['count_at'] ?? null;
            if (!awwwEstrusCryWasClaimed($encounter, $count) && is_int($countAt) &&
                $gap <= AWWW_ESTRUS_CRY_SAMPLE_SKEW_NS &&
                abs($receivedAt - $countAt) <= AWWW_ESTRUS_CRY_MAX_AGE_SECONDS) {
                return ['name' => $name, 'scope' => $scope, 'stamp' => $stamp, 'key' => $view['key'], 'count' => $count];
            }
        }
        // The native callback can reach Apache before the passive count sample.
        if (connection_aborted() || hrtime(true) >= $deadline) {
            // A matching callback can time out before the passive counter arrives.
            // Retire just the pending stage token so the line cannot resume after
            // this request releases its signal. Never manufacture or spend a count.
            if (!empty($view['active']) && isset($view['encounter']['reaction_id'])) {
                $state = $view['state'];
                unset($state['active']['reaction_id']);
                $outcome = awwwEstrusCommit($db, $npc, $state, $scope['init_id'] ?? null);
                if ($outcome === 'conflict' && !$cancelRetried) {
                    $cancelRetried = true;
                    continue;
                }
            }
            return null;
        }
        usleep(50000);
    } while (true);
}

function awwwEstrusPulse(): bool
{
    if (!chimInteractionAllowed() || connection_aborted()) {
        return false;
    }
    // An empty line keeps the native stream alive without queuing speech or a command.
    echo "\r\n";
    if (ob_get_level() > 0) {
        @ob_flush();
    }
    flush();
    return !connection_aborted();
}

function awwwEstrusWaitForMain(): bool
{
    $nextPulse = hrtime(true);
    $locked = SemaphoreWait('MAIN', $GLOBALS['SEMAPHORES_TIMEOUT'] ?? 300, 1003, static function () use (&$nextPulse): bool {
        $now = hrtime(true);
        if ($now < $nextPulse) {
            return !connection_aborted();
        }
        $nextPulse = $now + 5_000_000_000;
        return awwwEstrusPulse();
    });
    // Detect a disconnect since the last pulse and reset the client's idle clock for generation.
    return $locked && awwwEstrusPulse();
}

function awwwEstrusClaimCry(
    object $db,
    array $request,
    #[SensitiveParameter] array $prepared,
    mixed $name,
    mixed $profile
): ?array {
    $stamp = awwwEstrusTimestamp($request[1] ?? null, 1);
    $scope = $prepared['scope'];
    if (!awwwEstrusName($name) || $name !== $prepared['name'] || $stamp !== $prepared['stamp'] ||
        $profile !== md5($name) || awwwEstrusCurrentScope($db, $request[1]) !== $scope || connection_aborted()) {
        return null;
    }

    $count = $prepared['count'];
    for ($attempt = 0; $attempt < 2; $attempt++) {
        $npc = awwwEstrusNpc($db, $name);
        $view = awwwEstrusCrySnapshot($npc, $scope, $name);
        if (($view['key'] ?? null) !== $prepared['key']) {
            return null;
        }
        $encounter = $view['encounter'];
        if (($encounter['count'] ?? 0) < $count || awwwEstrusCryWasClaimed($encounter, $count) ||
            (!$view['active'] && !awwwEstrusCryBeforeClose($encounter, $stamp))) {
            return null;
        }
        [$npcId, $ref, $mark, $actorId] = $view['key'];
        if ($attempt === 0 && (str_starts_with($ref, 'FF') || isset($encounter['registered_ref'])) &&
            !awwwEstrusRequestProof($name, $ref, $scope, $mark, $actorId, $npcId)) {
            return null;
        }
        if (awwwEstrusCurrentScope($db, $request[1]) !== $scope || !chimInteractionAllowed() || connection_aborted()) {
            return null;
        }

        $slot = $view['active'] ? 'active' : 'completed';
        $state = $view['state'];
        $claims = $encounter['cry_claims'] ?? [];
        $floor = $encounter['cry_floor'] ?? $encounter['cry_count'] ?? 0;
        $claims[] = $count;
        if (count($claims) > AWWW_ESTRUS_CRY_MAX_CLAIMS) {
            sort($claims, SORT_NUMERIC);
            $floor = array_shift($claims);
        }
        // MAIN acquisition is not FIFO. A later cry cannot spend an earlier verified count.
        $state[$slot]['cry_floor'] = $floor;
        $state[$slot]['cry_claims'] = $claims;
        $state[$slot]['cry_count'] = max($encounter['cry_count'] ?? 0, $count);
        $state[$slot]['cry_ts'] = max($encounter['cry_ts'] ?? 0, $stamp);
        $outcome = awwwEstrusCommit($db, $npc, $state, $scope['init_id'] ?? null);
        if ($outcome === 'conflict') {
            continue;
        }
        if ($outcome !== 'applied') {
            error_log('awww_bridge estrus_cry_unconfirmed');
            return null;
        }
        if (awwwEstrusCurrentScope($db, $request[1]) !== $scope) {
            return null;
        }
        return ['source' => awwwEstrusSource($encounter['set']), 'ended' => !$view['active']];
    }
    return null;
}
