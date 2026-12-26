<?php
declare(strict_types=1);

require_once __DIR__ . '/estrus.php';
require_once __DIR__ . '/estrus_voice.php';

const AWWW_ESTRUS_CRY_EVENT = 'ext_awww_estrus_cry';
// The NPC callback preceded the confirmed sample by 1.786 seconds in game.
// Wait outside MAIN, still inside the native three-second correlation window.
const AWWW_ESTRUS_CRY_SAMPLE_WAIT_MS = 2500;
const AWWW_ESTRUS_CRY_MAX_CLAIMS = 64;
// Both CHIM natives stamp their packets with the same nanosecond clock.
const AWWW_ESTRUS_CRY_SAMPLE_SKEW_NS = 3_000_000_000;

// Cover ingress through the claim, including callbacks that arrive
// before their sample. The expiring count ticket covers synthesis.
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
    // This snapshot also serves reactions. Cries separately check freshness through delivery.
    $view = awwwEstrusPromptSnapshot($state, $scope, time(), PHP_INT_MAX, PHP_INT_MAX, $npc['refid'], $actorId);
    if ($view === null || ($view['encounter']['load'] ?? null) !== $scope['load']) {
        return null;
    }
    return $view + ['state' => $state, 'key' => [$npcId, $view['ref'], $view['encounter']['id'], $actorId]];
}

function awwwEstrusCryWasClaimed(array $encounter, int $count): bool
{
    // A resumed worker must never speak behind a newer claim, including
    // encounters upgraded from versions that allowed holes in the ledger.
    return $count <= max($encounter['cry_count'] ?? 0, $encounter['cry_floor'] ?? 0) ||
        in_array($count, $encounter['cry_claims'] ?? [], true);
}

function awwwEstrusCryFresh(array $prepared, int $now): bool
{
    $at = $prepared['count_at'] ?? null;
    return is_int($at) && $now >= $at && $now - $at <= AWWW_ESTRUS_CRY_MAX_AGE_SECONDS;
}

function awwwEstrusCryStampUsed(array $encounter, int $stamp): bool
{
    // Native and listener timestamps may cross. A spent stamp cannot be reused.
    return ($encounter['cry_ts'] ?? null) === $stamp ||
        in_array($stamp, $encounter['cry_stamps'] ?? [], true);
}

function awwwEstrusCryBeforeClose(array $encounter, int $stamp): bool
{
    $end = $encounter['ended_ts'] ?? null;
    // The engine dispatches the orgasm and end callbacks independently.
    return is_int($end) && $stamp - $end <= AWWW_ESTRUS_CRY_SAMPLE_SKEW_NS;
}

// Both transports must pass the same lock, identity proof and atomic count claim.
function awwwEstrusRouteCry(array &$gameRequest, array $event): bool
{
    awwwEstrusSignalCry();
    try {
        // Confirm the count while it is fresh, before competing with another voice.
        $prepared = awwwEstrusPrepareCry($GLOBALS['db'], $gameRequest, $event, $_GET['profile'] ?? null);
        if ($prepared !== null && chimInteractionAllowed() && awwwEstrusWaitForVoice($prepared)) {
            // Only the count ticket lasts through the response. Never take MAIN.
            $GLOBALS['AUTOFILL_CUSTOM_PROFILES'] = false;
            $GLOBALS['external_fast_commands'][] = AWWW_ESTRUS_CRY_EVENT;
            $GLOBALS['awww_estrus_cry_event'] = $prepared;
            $gameRequest[0] = AWWW_ESTRUS_CRY_EVENT;
            $gameRequest[3] = '';
            return true;
        }
    } catch (Throwable) {
        error_log('awww_bridge estrus_cry_intake_error');
    }
    return false;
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

    $exact = !empty($event['cry']);
    if ($exact && ($event['count'] < 1 || $event['count'] > 2147483647)) {
        return null;
    }
    $cancelRetried = false;
    $possibleDuplicate = false;
    $start = hrtime(true);
    $deadline = $start + AWWW_ESTRUS_CRY_SAMPLE_WAIT_MS * 1_000_000;
    $candidate = null;
    do {
        $npc = awwwEstrusNpc($db, $name);
        $view = awwwEstrusCrySnapshot($npc, $scope, $name);
        if ($view !== null) {
            $encounter = $view['encounter'];
            if (($encounter['set'] ?? null) !== $event['set'] || !is_int($encounter['started_ts'] ?? null) ||
                $encounter['started_ts'] > $stamp || awwwEstrusCryStampUsed($encounter, $stamp) ||
                (!$view['active'] && !awwwEstrusCryBeforeClose($encounter, $stamp))) {
                return null;
            }
            $count = $encounter['count'] ?? 0;
            $countStamp = $encounter['count_ts'] ?? 0;
            $gap = abs($countStamp - $stamp);
            if ($exact) {
                // Unlike a native callback, a listener offer names its exact
                // sample. Never infer a neighbouring count or create evidence.
                $wanted = $event['count'];
                if ($view['ref'] !== $event['ref'] || $encounter['id'] !== $event['id'] ||
                    awwwEstrusCryWasClaimed($encounter, $wanted)) {
                    return null;
                }
                if ($count >= $wanted) {
                    $sample = $count === $wanted ? [
                        'seq' => $encounter['count_seq'] ?? null, 'stage' => $encounter['count_stage'] ?? null,
                        'ts' => $countStamp, 'at' => $encounter['count_at'] ?? null,
                    ] : ($encounter['cry_samples'][$wanted] ?? null);
                    if (($sample['seq'] ?? null) !== $event['seq'] || $sample['stage'] !== $event['stage'] ||
                        abs($sample['ts'] - $stamp) > AWWW_ESTRUS_CRY_SAMPLE_SKEW_NS ||
                        !is_int($sample['at']) || abs($receivedAt - $sample['at']) > AWWW_ESTRUS_CRY_MAX_AGE_SECONDS) {
                        return null;
                    }
                    return ['name' => $name, 'scope' => $scope, 'stamp' => $stamp, 'key' => $view['key'],
                        'count' => $wanted, 'count_at' => $sample['at']];
                }
                if (!$view['active'] || $encounter['seq'] >= $event['seq'] ||
                    hrtime(true) >= $deadline || connection_aborted()) {
                    return null;
                }
                usleep(50000);
                continue;
            }
            $previousStamp = $encounter['previous_count_ts'] ?? null;
            // An older callback may still be in flight. If this stamp
            // trails its sample, allow a closer sample to arrive before choosing.
            if ($candidate !== null && $candidate['key'] !== $view['key']) {
                return null;
            }
            if (is_int($previousStamp) && abs($previousStamp - $stamp) <= $gap) {
                // Only use an older count we actually saw before the change.
                if ($candidate === null || $candidate['count'] !== $count - 1 ||
                    abs($previousStamp - $stamp) === $gap ||
                    awwwEstrusCryWasClaimed($encounter, $candidate['count'])) {
                    return null;
                }
                return $candidate;
            }
            if ($countStamp - $stamp > AWWW_ESTRUS_CRY_SAMPLE_SKEW_NS) {
                return null;
            }
            $countAt = $encounter['count_at'] ?? null;
            if ($count > 0 && $gap <= AWWW_ESTRUS_CRY_SAMPLE_SKEW_NS && is_int($countAt) &&
                abs($receivedAt - $countAt) <= AWWW_ESTRUS_CRY_MAX_AGE_SECONDS) {
                $claimed = awwwEstrusCryWasClaimed($encounter, $count);
                if ($claimed) {
                    $possibleDuplicate = true;
                    $candidate = null;
                    unset($GLOBALS['awww_estrus_cry_signal']);
                } else {
                    if ($possibleDuplicate) {
                        awwwEstrusSignalCry();
                        $possibleDuplicate = false;
                    }
                    $candidate = ['name' => $name, 'scope' => $scope, 'stamp' => $stamp, 'key' => $view['key'],
                        'count' => $count, 'count_at' => $countAt];
                }
                // A future sample cannot be closer once the same interval has
                // elapsed. Never delay a matching sample that followed the callback.
                if (!$view['active'] || $stamp <= $countStamp || hrtime(true) >= min($deadline, $start + $gap)) {
                    return $candidate;
                }
            }
        }
        // The native callback can reach Apache before the passive count sample.
        if (connection_aborted()) {
            return null;
        }
        if (hrtime(true) >= $deadline) {
            if ($candidate !== null && $view !== null) {
                return $candidate;
            }
            // A matching callback can time out before the passive counter arrives.
            // Retire just the pending stage token so the line cannot resume after
            // this request releases its signal. Never manufacture or spend a count.
            if (!$possibleDuplicate && !empty($view['active']) && isset($view['encounter']['reaction_id'])) {
                $state = $view['state'];
                awwwEstrusInterruptReaction($state['active'], time());
                $outcome = awwwEstrusCommit($db, $npc, $state, $scope['init_id'] ?? null);
                if ($outcome === 'conflict' && !$cancelRetried) {
                    $cancelRetried = true;
                    continue;
                }
            }
            return null;
        }
        usleep($possibleDuplicate ? 150000 : 50000);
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

function awwwEstrusVoiceGroup(array $scope, array $key): string
{
    return json_encode(['awww-cry', $scope['load'], $key], JSON_THROW_ON_ERROR);
}

function awwwEstrusVoiceTicket(object $db, string $group, int $count): bool
{
    $ticket = $db->fetchOne('SELECT pg_try_advisory_lock_shared(hashtextextended($1, $2))::text AS ready',
        [$group, $count]);
    return ($ticket['ready'] ?? null) === 'true';
}

// A transaction-only probe is released as soon as the statement ends.
// An older voice loses priority at its deadline even if TTS never returns.
function awwwEstrusVoiceBusy(object $db, string $group, int $count): bool
{
    $probe = $db->fetchOne('SELECT pg_try_advisory_xact_lock(hashtextextended($1, $2))::text AS absent',
        [$group, $count]);
    return ($probe['absent'] ?? null) !== 'true';
}

// CHIM polls its semaphore without FIFO ordering. Advertise the exact
// count while waiting. These shared locks are scoped to this request's
// nonpersistent PostgreSQL connection, so a disconnected worker leaves
// neither a queue row nor a stale reservation.
function awwwEstrusWaitForVoice(array $prepared): bool
{
    $db = $GLOBALS['db'];
    $count = $prepared['count'];
    $group = awwwEstrusVoiceGroup($prepared['scope'], $prepared['key']);
    if (!awwwEstrusVoiceTicket($db, $group, $count)) {
        return false;
    }
    $nextPulse = hrtime(true);
    $alive = static function () use ($prepared, &$nextPulse): bool {
        if (connection_aborted() || !awwwEstrusCryFresh($prepared, time())) {
            return false;
        }
        if (hrtime(true) < $nextPulse) {
            return true;
        }
        $nextPulse = hrtime(true) + 5_000_000_000;
        return awwwEstrusPulse();
    };
    do {
        if (!$alive() || !SemaphoreWait('AWWW_ESTRUS_CRY', AWWW_ESTRUS_CRY_MAX_AGE_SECONDS, 1003, $alive)) {
            return false;
        }
        // Re-read under the voice lock. A slower prior synthesis can take
        // longer than the reorder grace without making a waiting worker absent.
        $npc = awwwEstrusNpc($db, $prepared['name']);
        $view = awwwEstrusCrySnapshot($npc, $prepared['scope'], $prepared['name']);
        if (($view['key'] ?? null) !== $prepared['key'] || awwwEstrusCryWasClaimed($view['encounter'], $count)) {
            return false;
        }
        $earlier = false;
        foreach ($view['encounter']['cry_samples'] ?? [] as $n => $sample) {
            $age = time() - $sample['at'];
            if ($n >= $count || $age > AWWW_ESTRUS_CRY_MAX_AGE_SECONDS) {
                continue;
            }
            // An unclaimed sample can still be waiting for its callback.
            // A claimed sample can still be waiting for its audio.
            if (($age <= 3 && !awwwEstrusCryWasClaimed($view['encounter'], $n)) ||
                awwwEstrusVoiceBusy($db, $group, $n)) {
                $earlier = true;
                break;
            }
        }
        if (!$earlier) {
            return awwwEstrusCryFresh($prepared, time()) && awwwEstrusPulse();
        }
        if (!SemaphoreManager::release('AWWW_ESTRUS_CRY')) {
            return false;
        }
        usleep(75000);
    } while (true);
}

function awwwEstrusCryEnabled(): bool
{
    return awwwEstrusEnabled() &&
        (!function_exists('_getNsfwSetting') || _getNsfwSetting('NSFW_SCENE_SPEAK_ON_ORGASM', true));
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
    if (!awwwEstrusCryFresh($prepared, time()) || !awwwEstrusName($name) || $name !== $prepared['name'] || $stamp !== $prepared['stamp'] ||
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
            awwwEstrusCryStampUsed($encounter, $stamp) ||
            (!$view['active'] && !awwwEstrusCryBeforeClose($encounter, $stamp))) {
            return null;
        }
        [$npcId, $ref, $mark, $actorId] = $view['key'];
        if ($attempt === 0 && (str_starts_with($ref, 'FF') || isset($encounter['registered_ref'])) &&
            !awwwEstrusRequestProof($name, $ref, $scope, $mark, $actorId, $npcId)) {
            return null;
        }
        if (!awwwEstrusCryFresh($prepared, time()) || awwwEstrusCurrentScope($db, $request[1]) !== $scope ||
            !chimInteractionAllowed() || connection_aborted()) {
            return null;
        }

        $slot = $view['active'] ? 'active' : 'completed';
        $state = $view['state'];
        $claims = $encounter['cry_claims'] ?? [];
        $floor = $encounter['cry_floor'] ?? $encounter['cry_count'] ?? 0;
        $claims[] = $count;
        $stamps = $encounter['cry_stamps'] ?? [];
        $stamps[$count] = $stamp;
        if (count($claims) > AWWW_ESTRUS_CRY_MAX_CLAIMS) {
            sort($claims, SORT_NUMERIC);
            $floor = array_shift($claims);
            unset($stamps[$floor]);
        }
        $state[$slot]['cry_stamps'] = $stamps;
        // Keep the bounded stamp ledger for replays and a monotonic high-water mark for order.
        $state[$slot]['cry_floor'] = $floor;
        $state[$slot]['cry_claims'] = $claims;
        $state[$slot]['cry_count'] = $count;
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
        return ['source' => awwwEstrusSource($encounter['set']), 'ended' => !$view['active'],
            'phase' => awwwEstrusPhase($encounter['set'], $encounter['stage'] ?? null, true, $view['active']),
            'recent' => $encounter['recent_cries'] ?? []];
    }
    return null;
}

// Refresh the claim before synthesis and again at the wire. A later count
// or End may move the claim, but another actor, encounter or load cannot use it.
function awwwEstrusClaimView(array $prepared): ?array
{
    try {
        $db = $GLOBALS['db'];
        $scope = $prepared['scope'];
        $name = $prepared['name'];
        if (($GLOBALS['HERIKA_NAME'] ?? null) !== $name || ($_GET['profile'] ?? null) !== md5($name) ||
            connection_aborted() || !chimInteractionAllowed() || !awwwEstrusCryEnabled() ||
            awwwEstrusCurrentScope($db, (string) $prepared['stamp']) !== $scope) {
            return null;
        }
        $npc = awwwEstrusNpc($db, $name);
        $view = awwwEstrusCrySnapshot($npc, $scope, $name);
        if (($view['key'] ?? null) !== $prepared['key'] ||
            !awwwEstrusCryFresh($prepared, time()) ||
            ($view['encounter']['cry_count'] ?? null) !== $prepared['count'] ||
            ($view['encounter']['cry_stamps'][$prepared['count']] ?? null) !== $prepared['stamp']) {
            return null;
        }
        return $view + ['npc' => $npc];
    } catch (Throwable) {
        return null;
    }
}

function awwwEstrusApproveCry(array $prepared, #[SensitiveParameter] string $line): bool
{
    for ($attempt = 0; $attempt < 2; ++$attempt) {
        $view = awwwEstrusClaimView($prepared);
        if ($view === null) {
            return false;
        }
        try {
            $state = $view['state'];
            $slot = $view['active'] ? 'active' : 'completed';
            $recent = $state[$slot]['recent_cries'] ?? [];
            $recent[] = awwwEstrusReactionSignature($line);
            $state[$slot]['recent_cries'] = array_slice($recent, -8);
            if (awwwEstrusCommit($GLOBALS['db'], $view['npc'], $state, $prepared['scope']['init_id'] ?? null) !== 'conflict') {
                return true;
            }
        } catch (Throwable) {
            // Optional wording history cannot cost a verified cry.
            error_log('awww_bridge estrus_cry_wording_unconfirmed');
            return true;
        }
    }
    return awwwEstrusClaimView($prepared) !== null;
}
