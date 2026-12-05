<?php
declare(strict_types=1);

require_once __DIR__ . '/estrus.php';

const AWWW_ESTRUS_CRY_EVENT = 'ext_awww_estrus_cry';
const AWWW_ESTRUS_CRY_SAMPLE_WAIT_MS = 600;
const AWWW_ESTRUS_CRY_MAX_AGE_SECONDS = 15;
// Both CHIM natives stamp their packets with the same nanosecond clock.
const AWWW_ESTRUS_CRY_SAMPLE_SKEW_NS = 3_000_000_000;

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

function awwwEstrusClaimCry(
    object $db,
    array $request,
    #[SensitiveParameter] array $event,
    mixed $name,
    mixed $profile
): ?string {
    $stamp = awwwEstrusTimestamp($request[1] ?? null, 1);
    if ($stamp === null || awwwEstrusTimestamp($request[2] ?? null, 5) === null ||
        !awwwEstrusName($name) || $name !== $event['name'] || $profile !== md5($name)) {
        return null;
    }
    $scope = awwwEstrusCurrentScope($db, $request[1]);
    if ($scope === null) {
        return null;
    }

    $deadline = hrtime(true) + AWWW_ESTRUS_CRY_SAMPLE_WAIT_MS * 1_000_000;
    $activeSeconds = awwwEstrusDuration('active', AWWW_ESTRUS_ACTIVE_SECONDS);
    $claim = null;
    for ($attempt = 0; $attempt < 2; $attempt++) {
        do {
            $npc = awwwEstrusNpc($db, $name);
            if (($npc['npc_name'] ?? null) !== $name || !is_string($npc['refid'] ?? null)) {
                return null;
            }
            $state = awwwEstrusDecodeState($npc['state']);
            $now = time();
            $actorId = $state['actor_id'] ?? null;
            $npcId = (int) $npc['id'];
            $ref = awwwEstrusRef($npc['refid']);
            $bound = str_starts_with($ref ?? '', 'FF') ?
                awwwActorBound(awwwActorState($npc['identity'] ?? null), $scope, $npcId) : null;
            if ($actorId !== $bound) {
                return null;
            }
            $snapshot = awwwEstrusPromptSnapshot($state, $scope, $now, $activeSeconds, 0, $npc['refid'], $actorId);
            if ($snapshot === null || !$snapshot['active']) {
                return null;
            }
            $active = $snapshot['encounter'];
            if (($active['set'] ?? null) !== $event['set'] || !is_int($active['started_ts'] ?? null) ||
                $active['started_ts'] > $stamp || ($active['cry_ts'] ?? 0) >= $stamp) {
                return null;
            }
            $count = $active['count'] ?? 0;
            $candidate = [$npcId, $snapshot['ref'], $active['id'], $count, $actorId];
            if ($claim !== null && $candidate !== $claim) {
                return null;
            }
            $countStamp = $active['count_ts'] ?? 0;
            $gap = abs($countStamp - $stamp);
            $previousStamp = $active['previous_count_ts'] ?? null;
            if ($countStamp - $stamp > AWWW_ESTRUS_CRY_SAMPLE_SKEW_NS ||
                (is_int($previousStamp) && abs($previousStamp - $stamp) <= $gap)) {
                return null;
            }
            if ($count > ($active['cry_count'] ?? 0) && is_int($active['count_at'] ?? null) &&
                $gap <= AWWW_ESTRUS_CRY_SAMPLE_SKEW_NS &&
                $now - $active['count_at'] <= AWWW_ESTRUS_CRY_MAX_AGE_SECONDS) {
                break;
            }

            // The OStim listener and ShARMAT can enqueue their callbacks in either order.
            if ($attempt > 0 || hrtime(true) >= $deadline || connection_aborted()) {
                return null;
            }
            usleep(50000);
        } while (true);

        if ($claim === null && str_starts_with($snapshot['ref'], 'FF') &&
            !awwwEstrusRequestProof($name, $snapshot['ref'], $scope, $active['id'], $actorId, $npcId)) {
            return null;
        }
        $claim = $candidate;
        if (awwwEstrusCurrentScope($db, $request[1]) !== $scope ||
            time() - $active['count_at'] > AWWW_ESTRUS_CRY_MAX_AGE_SECONDS) {
            return null;
        }

        $state['active']['cry_count'] = $count;
        $state['active']['cry_ts'] = $stamp;
        $outcome = awwwEstrusCommit($db, $npc, $state, $scope['init_id'] ?? null);
        if ($outcome === 'conflict') {
            continue;
        }
        if ($outcome !== 'applied') {
            error_log('awww_bridge estrus_cry_unconfirmed');
            return null;
        }
        return awwwEstrusCurrentScope($db, $request[1]) === $scope ? awwwEstrusSource($event['set']) : null;
    }
    return null;
}
