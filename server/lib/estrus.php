<?php
declare(strict_types=1);

require_once __DIR__ . '/estrus_proof.php';
require_once __DIR__ . '/actor_identity.php';

const AWWW_ESTRUS_EVENT = 'ext_passive_awww_estrus';
const AWWW_ESTRUS_ACTIVE_SECONDS = 300;
const AWWW_ESTRUS_AFTERMATH_SECONDS = 1800;
const AWWW_ESTRUS_MAX_SECONDS = 86400;
const AWWW_ESTRUS_CRY_MAX_AGE_SECONDS = 15;
const AWWW_ESTRUS_REACTION_COOLDOWN = 25;
// Includes connector latency and voice synthesis, independent of the next roll.
const AWWW_ESTRUS_REACTION_LIFETIME = 35;
const AWWW_ESTRUS_STEP_GRACE = 20;
const AWWW_ESTRUS_LONG_SETS = ['tentacle01', 'tentacle02', 'machine01', 'etc02'];
const AWWW_ESTRUS_SHORT_SETS = ['machine02', 'etc01', 'etc07', 'etc08', 'etc09'];

function awwwEstrusScene(string $scene): ?array
{
    if (preg_match('/\Aestrus_(tentacle0[12]|machine0[12]|etc0[12789])_([se])([1-9])([1-6]?)\z/', strtolower($scene), $m) !== 1) {
        return null;
    }
    [, $set, $kind, $stage, $variation] = $m;
    $long = in_array($set, AWWW_ESTRUS_LONG_SETS, true);
    $loopEnd = $long ? 8 : 6;
    $stageNumber = (int) $stage;
    if ($kind === 'e') {
        if (in_array($set, ['etc07', 'etc08', 'etc09'], true) ||
            !in_array($stageNumber, [1, 4, 6, $loopEnd], true) || !in_array($variation, ['', '1'], true)) {
            return null;
        }
    } elseif (($stageNumber > $loopEnd && $stageNumber !== 9) ||
        ($variation !== '' && !in_array($stageNumber, [4, 6, $loopEnd], true))) {
        return null;
    }
    return [$set, $kind . $stage . $variation];
}

function awwwEstrusName(mixed $name): bool
{
    return is_string($name) && trim($name) === $name && $name !== 'The Narrator' &&
        preg_match('/\A[^|"\\\\\x00-\x1f\x7f]{1,80}\z/u', $name) === 1 && strlen($name) <= 80;
}

function awwwEstrusTimestamp(mixed $raw, int $min): ?int
{
    if (!is_string($raw) || strlen($raw) > 19 || !ctype_digit($raw)) {
        return null;
    }
    $number = (int) $raw;
    $canonical = ltrim($raw, '0');
    return $number >= $min && (string) $number === ($canonical === '' ? '0' : $canonical) ? $number : null;
}

function awwwEstrusParse(#[SensitiveParameter] array $request): ?array
{
    $type = $request[0] ?? null;
    $payload = $request[3] ?? null;
    $ts = awwwEstrusTimestamp($request[1] ?? null, 1);
    $gamets = awwwEstrusTimestamp($request[2] ?? null, 5);
    if (!is_string($type) || strcasecmp($type, AWWW_ESTRUS_EVENT) !== 0 ||
        $ts === null || $gamets === null || !is_string($payload) || strlen($payload) > 768) {
        return null;
    }
    $event = json_decode($payload, true, 4);
    if (!is_array($event)) {
        return null;
    }
    // Skyrim can vary the capitalization of protocol tokens.
    foreach (['kind', 'set', 'scene', 'challenge'] as $field) {
        if (is_string($event[$field] ?? null)) {
            $event[$field] = strtolower($event[$field]);
        }
    }
    $kind = $event['kind'] ?? null;
    $id = $event['encounter_id'] ?? null;
    $seq = $event['seq'] ?? null;
    $formid = $event['formid'] ?? null;
    if (!in_array($kind, ['start', 'sample', 'end', 'proof'], true) ||
        !is_string($id) || preg_match('/\A([1-9][0-9]{0,9})-([1-9][0-9]{0,9})\z/', $id, $parts) !== 1 ||
        (int) $parts[1] > 2147483647 || (int) $parts[2] > 2147483647 ||
        !awwwEstrusName($event['name'] ?? null) ||
        !is_int($formid) || $formid === 0 || $formid < -2147483648 || $formid > 2147483647) {
        return null;
    }
    $dynamic = $formid >= -16777216 && $formid < 0;
    $version = $event['v'] ?? null;
    if ($dynamic ? $version !== 2 : !in_array($version, [1, 3], true)) {
        return null;
    }
    if (array_key_exists('actor_id', $event)) {
        $actorId = awwwActorId($event['actor_id']);
        if (!$dynamic || $actorId === null) {
            return null;
        }
        $event['actor_id'] = $actorId;
    }
    if ($kind === 'proof') {
        $challenge = $event['challenge'] ?? null;
        if ($version === 1 || !is_string($challenge) || preg_match('/\A[0-9a-f]{32}\z/', $challenge) !== 1 ||
            array_diff(array_keys($event), ['v', 'kind', 'encounter_id', 'name', 'formid', 'challenge', 'actor_id']) !== []) {
            return null;
        }
        return $event;
    }
    if (!is_int($seq) || $seq < 1 || $seq > 2147483647) {
        return null;
    }
    $allowedFacts = match ($kind) {
        'start' => ['set'],
        'sample' => ['scene', 'count'],
        'end' => ['scene', 'count', 'escape_started'],
    };
    if (array_diff(array_keys($event), ['v', 'kind', 'encounter_id', 'seq', 'name', 'formid', 'actor_id', ...$allowedFacts]) !== [] ||
        (array_key_exists('count', $event) && (!is_int($event['count']) || $event['count'] < 0 || $event['count'] > 2147483647)) ||
        (array_key_exists('set', $event) && !in_array($event['set'], [...AWWW_ESTRUS_LONG_SETS, ...AWWW_ESTRUS_SHORT_SETS], true)) ||
        (array_key_exists('scene', $event) && (!is_string($event['scene']) || strlen($event['scene']) > 48)) ||
        (array_key_exists('escape_started', $event) && !is_bool($event['escape_started']))) {
        return null;
    }
    $event['nonce'] = $parts[1];
    $event['counter'] = (int) $parts[2];
    $event['ts'] = $ts;
    $event['gamets'] = $gamets;
    return $event;
}

function awwwEstrusScope(
    #[SensitiveParameter] array $row,
    #[SensitiveParameter] mixed $header,
    mixed $lease,
    mixed $requestTimestamp = null
): ?array {
    if (!is_resource($lease) || !is_string($header) || $header === '' || $header === 'blocked') {
        return null;
    }
    if ($header === 'legacy') {
        $initId = awwwEstrusTimestamp($row['init_id'] ?? null, 1);
        $initTs = awwwEstrusTimestamp($row['init_ts'] ?? null, 1);
        $requestTs = awwwEstrusTimestamp($requestTimestamp, 1);
        if (!in_array($row['mode'] ?? null, [null, 'false'], true) ||
            $initId === null || $initTs === null || $requestTs === null || $requestTs <= $initTs) {
            return null;
        }
        // Ordinary CHIM prunes history on init. Keep both prompt windows inside this load.
        $load = hash('sha256', "legacy:$initId:$initTs");
        return ['character' => "legacy:$load", 'load' => $load, 'init_id' => $initId];
    }
    if (($row['mode'] ?? null) !== 'true') {
        return null;
    }
    $session = json_decode((string) ($row['session'] ?? ''), true, 4);
    $character = $session['character_id'] ?? null;
    $token = $session['token'] ?? null;
    if (($session['status'] ?? null) !== 'ready' || !is_int($session['profile_id'] ?? null) ||
        $session['profile_id'] < 1 || !is_string($character) || $character === '' ||
        $character !== ($row['character'] ?? null) || !is_string($token) || !hash_equals($token, $header)) {
        return null;
    }
    return ['character' => $character, 'load' => hash('sha256', $token)];
}

function awwwEstrusRef(mixed $refid): ?string
{
    if (!is_string($refid) || preg_match('/\A(?:0x)?([a-f0-9]{8})\z/i', $refid, $match) !== 1) {
        return null;
    }
    $normalized = strtoupper($match[1]);
    return $normalized === '00000000' ? null : $normalized;
}

// Only load-order bits may differ. The game must separately attest to the exact live actor.
function awwwEstrusCompatibleRefs(string $registered, string $observed): bool
{
    if (str_starts_with($registered, 'FE') && str_starts_with($observed, 'FE')) {
        return substr($registered, 5) === substr($observed, 5);
    }
    return hexdec(substr($registered, 0, 2)) < 0xFE && hexdec(substr($observed, 0, 2)) < 0xFE &&
        !str_starts_with($registered, '00') && !str_starts_with($observed, '00') &&
        substr($registered, 2) === substr($observed, 2);
}

// Invalidate old words at once. Only the generating request, if it is
// actually still in flight, can exchange this token for a fresh opportunity.
function awwwEstrusInterruptReaction(array &$active, int $now): void
{
    $age = $now - ($active['reaction_at'] ?? 0);
    if (isset($active['reaction_id'], $active['reaction_slot']) && $age >= 0 && $age <= AWWW_ESTRUS_REACTION_LIFETIME) {
        $active['interrupted'] = $active['reaction_id'];
    }
    unset($active['reaction_id'], $active['reaction_origin']);
}

function awwwEstrusReturnOpportunity(array &$active, string $id, int $now): bool
{
    $age = $now - ($active['reaction_at'] ?? 0);
    if (!isset($active['reaction_slot']) || $age < 0 || $age > AWWW_ESTRUS_REACTION_LIFETIME ||
        ($active['reaction_id'] ?? $active['interrupted'] ?? null) !== $id) {
        return false;
    }
    $active['deferred'] = ['slot' => $active['reaction_slot'], 'until' => $now + 45];
    unset($active['reaction_at'], $active['reaction_id'], $active['reaction_origin'],
        $active['reaction_slot'], $active['interrupted']);
    return true;
}

function awwwEstrusAdvance(
    #[SensitiveParameter] array $previous,
    array $scope,
    #[SensitiveParameter] array $event,
    int $now
): ?array {
    $actorRef = awwwEstrusRef(sprintf('%08X', $event['formid'] & 0xffffffff));
    $dynamic = str_starts_with($actorRef ?? '', 'FF');
    if ($actorRef === null || ($dynamic && ($event['v'] ?? null) !== 2) || $event['kind'] === 'proof') {
        return null;
    }
    $actorId = $event['actor_id'] ?? null;
    $sameActor = ($previous['v'] ?? null) === 2 && ($previous['character'] ?? null) === $scope['character'] &&
        ($previous['actor_id'] ?? null) === $actorId &&
        ($actorId !== null || ($previous['actor_ref'] ?? null) === $actorRef);
    $active = $sameActor ? ($previous['active'] ?? null) : null;
    $completed = $sameActor ? ($previous['completed'] ?? null) : null;
    $cursor = $sameActor ? ($previous['cursor'] ?? null) : null;
    $kind = $event['kind'];

    if ($kind === 'start') {
        // A paired load rotates the server token. For that token one nonce and a high-water counter
        // cover all starts, including a replay older than the last completed encounter.
        if ($event['seq'] !== 1 || (($cursor['load'] ?? null) === $scope['load'] &&
            (($cursor['nonce'] ?? null) !== $event['nonce'] || ($cursor['counter'] ?? 0) >= $event['counter']))) {
            return null;
        }
        $cursor = ['load' => $scope['load'], 'nonce' => $event['nonce'], 'counter' => $event['counter']];
        if ($dynamic && $actorId === null) {
            $completed = null;
        }
        $active = ['id' => $event['encounter_id'], 'load' => $scope['load'], 'set' => $event['set'] ?? null,
            'started_ts' => $event['ts']];
        if (isset($event['registered_ref'])) {
            $active['registered_ref'] = $event['registered_ref'];
        }
    } elseif (($active['load'] ?? null) !== $scope['load'] || ($active['id'] ?? null) !== $event['encounter_id'] ||
        $event['seq'] <= ($active['seq'] ?? 0) || $event['gamets'] < ($active['gamets'] ?? 0)) {
        return null;
    } else {
        $scene = isset($event['scene']) ? awwwEstrusScene($event['scene']) : null;
        if ($scene !== null && $scene[0] !== $active['set']) {
            return null;
        }
        if ($scene !== null) {
            if (awwwEstrusBaseStage($active['stage'] ?? '') !== awwwEstrusBaseStage($scene[1])) {
                // Delivery may trail one forward step. A reversal must never revive old speech.
                if (!awwwEstrusNextPhase($scene[0], $active['stage'] ?? '', $scene[1])) {
                    unset($active['reaction_id'], $active['reaction_origin']);
                }
                unset($active['reaction_slot'], $active['deferred'], $active['interrupted']);
                $active['phase_at'] = $now;
            }
            $active['stage'] = $scene[1];
        }
        if (isset($event['count'], $active['set'])) {
            if ($event['count'] > ($active['count'] ?? 0)) {
                awwwEstrusInterruptReaction($active, $now);
                // The next passive sample may overtake an exact listener offer.
                // Remember only observed increases, never infer skipped counts.
                if (isset($active['count_seq'], $active['count_ts'], $active['count_at'])) {
                    $active['cry_samples'][$active['count']] = [
                        'seq' => $active['count_seq'], 'stage' => $active['count_stage'],
                        'ts' => $active['count_ts'], 'at' => $active['count_at'],
                    ];
                    $samples = array_filter($active['cry_samples'],
                        static fn(array $sample): bool => $sample['at'] >= $now - AWWW_ESTRUS_CRY_MAX_AGE_SECONDS);
                    ksort($samples, SORT_NUMERIC);
                    $active['cry_samples'] = array_slice($samples, -16, null, true);
                }
                $active['previous_count_ts'] = $active['count_ts'] ?? null;
                $active['count_at'] = $now;
                $active['count_ts'] = $event['ts'];
                $active['count_seq'] = $event['seq'];
                $active['count_stage'] = $scene[1] ?? null;
            }
            $active['count'] = max($active['count'] ?? 0, $event['count']);
        }
    }

    $active['seq'] = $event['seq'];
    $active['gamets'] = $event['gamets'];
    $active['at'] = $now;
    if ($kind === 'end') {
        $completed = $active;
        unset($completed['recent_reactions'], $completed['reaction_id'], $completed['reaction_origin'],
            $completed['reaction_slot'], $completed['deferred'], $completed['interrupted']);
        $completed['ended_ts'] = $event['ts'];
        $completed['escape_started'] = $event['escape_started'] ?? null;
        $completed['history_claimed'] = !$dynamic;
        $active = null;
    }
    $next = ['v' => 2, 'actor_ref' => $actorRef, 'character' => $scope['character'],
        'active' => $active, 'completed' => $completed, 'cursor' => $cursor];
    if ($actorId !== null) {
        $next['actor_id'] = $actorId;
    }
    return $next;
}

function awwwEstrusEncounterPrompt(array $state, bool $active): string
{
    // This in-world account is prompt text. The stored set and stage record the observed game state.
    $opening = match ($state['set'] ?? null) {
        'tentacle01', 'tentacle02' => "Dark conjured tentacles — the kind whispered of in Sanguine's curses or Apocrypha's horrors — erupted around you and caught you. ",
        'machine01', 'machine02' => 'A strange Dwemer mechanical contraption snapped into place around you, locking you into its restraints with animated metal arms and rods. ',
        'etc01', 'etc02' => 'A slick, monstrous subterranean creature lunged out and pinned you down. ',
        'etc07' => 'A slick, monstrous creature ambushed you on a bedroll and pinned you down. ',
        'etc08' => 'A slick, monstrous creature ambushed you on a bed and pinned you down. ',
        'etc09' => 'A living, viscous ooze surged over you, clinging to your body and holding you fast. ',
        default => '',
    };
    $status = $active ? 'The encounter is still happening.' : 'The encounter has ended.';
    return $opening . $status . awwwEstrusFacts($state, true, $active);
}

function awwwEstrusPoseText(string $clause, bool $forPrompt, bool $active): string
{
    $lead = $forPrompt ? ($active ? 'You are ' : 'You were ') : 'They were ';
    $possessive = $forPrompt ? 'your' : 'their';
    return $lead . str_replace('{p}', $possessive, $clause);
}

function awwwEstrusPose(string $set, string $stage, bool $forPrompt, bool $active): ?string
{
    // Derived offline from Estrus 0.2.5 XP32 forward kinematics and AnimObject meshes.
    $clause = match ($set) {
        'tentacle01' => match ($stage) {
            's1' => 'standing upright with {p} knees pressed together and {p} arms thrown wide.',
            's2' => 'standing upright with {p} arms pulled behind {p} back.',
            's3' => 'leaning back on {p} feet with {p} knees parted and {p} hands held behind {p} back.',
            's41', 's42', 's43' => 'hoisted high in midair in an upright posture with {p} hands bound behind {p} back and {p} knees parted.',
            's44' => 'hoisted high in midair with {p} knees pulled higher and spread wide.',
            's45' => 'hoisted high in midair and leaned far back with {p} thighs spread wide apart.',
            's46' => 'suspended reclined in midair with one knee hoisted higher than the other.',
            's5' => 'hoisted upright with {p} legs pressed together and {p} hands pinned behind {p} back.',
            's61', 's62', 's63', 's64' => 'suspended on {p} back high in midair with both legs hoisted above {p} head and spread wide open.',
            's65', 's66' => 'suspended tilted back in midair with one leg hoisted overhead and {p} thighs forced wide.',
            's7' => 'suspended arched horizontally on {p} back with {p} hands bound behind {p} head and {p} legs hanging down.',
            's81', 's82', 's84', 's86' => 'held in a suspended back-arch with {p} knees spread wide open and {p} hands pinned behind {p} back.',
            's83' => 'held arched nearly flat on {p} back with {p} knees splayed wide and one foot hooked higher.',
            's85' => 'suspended in a wide-legged squat just off the ground with {p} hands pinned behind {p} back.',
            'e1' => 'standing upright, twisting and reaching forward to break free.',
            'e4' => 'tilted upside-down in midair with {p} legs overhead, thrashing to break free.',
            'e6' => 'suspended in a wide straddle, twisting to pull loose.',
            'e8' => 'crouched reclined in the tentacles, straining with {p} arms behind {p} back.',
            default => null,
        },
        'tentacle02' => match ($stage) {
            's1' => 'crouched low near the ground with {p} knees tucked in.',
            's2', 's3', 's41', 's42', 's43', 's44' => 'seated reclined low in the tentacles with {p} feet near the ground and {p} knees spread wide.',
            's45' => 'pinned crouched forward low to the ground with {p} knees parted wide.',
            's46' => 'hunched low over the tentacle mound with {p} chest down and {p} knees splayed wide.',
            's5' => 'rocked backward near the ground with {p} knees wide and one leg lifted high.',
            's61', 's62', 's63', 's64' => 'reclined on the tentacle mound in a deep vertical split, one foot low and the other leg hoisted overhead.',
            's65' => 'tilted head-down toward the ground with one leg hoisted high in the air.',
            's66' => 'propped reclined on the tentacles with one leg raised high forward.',
            's7' => 'pressed chest-and-head down near the ground with {p} hips slightly lifted and knees apart.',
            's81', 's82', 's83', 's84', 's85', 's86' => 'pinned upside-down on {p} shoulders with {p} hips hoisted above {p} head and {p} legs spread wide in the air.',
            'e1' => 'rising onto {p} feet, leaning forward to pull free.',
            'e4' => 'bent forward low over the ground, straining with {p} arms.',
            'e6' => 'crouched low, swinging one leg free while twisting.',
            'e8' => 'inverted on {p} back with legs tucked together upward.',
            default => null,
        },
        'machine01' => match ($stage) {
            's1' => 'leaned back into the contraption with {p} knees raised.',
            's2', 's3', 's41', 's42', 's43', 's45' => 'suspended reclined in the mechanical frame with {p} hands pinned behind {p} back and {p} legs hanging below.',
            's44', 's46' => 'suspended nearly horizontal on {p} back in the contraption with {p} hands locked behind {p} back and {p} knees bent.',
            's5', 's61', 's62', 's63', 's64', 's65', 's66' => 'strapped horizontally on {p} back high on the frame with {p} knees braced wide apart.',
            's7' => 'stretched flat on {p} back along the frame with {p} arms pinned straight back behind {p} head.',
            's81', 's82', 's83', 's84', 's85', 's86' => 'strapped supine across the frame with {p} knees splayed wide open and {p} hands locked behind {p} back.',
            'e1' => 'standing upright clear of the restraints.',
            'e4', 'e6', 'e8' => 'straining reclined inside the open frame restraints.',
            default => null,
        },
        'machine02' => match ($stage) {
            's1' => 'braced upright inside the tall mechanical frame.',
            's2', 's3', 's41', 's42', 's44', 's45' => 'suspended high off the ground pitched slightly forward in the upright frame with {p} legs spread wide.',
            's43', 's46' => 'suspended upright in the frame with {p} torso straight and {p} knees held wide.',
            's5', 's61', 's62', 's63', 's64', 's65', 's66' => 'held seated high off the floor with {p} legs stretched forward and spread wide apart.',
            'e1' => 'standing forward on {p} feet clear of the machine.',
            'e4', 'e6' => 'twisting suspended inside the frame with legs kicking.',
            default => null,
        },
        'etc01' => match ($stage) {
            's1' => 'standing upright with {p} arms thrown out wide.',
            's2', 's3' => 'hoisted clear of the ground with {p} arms pinned wide.',
            's41', 's43', 's44', 's5' => 'suspended pitched forward in the creature mass with {p} arms spread out wide.',
            's42' => 'suspended leaning backward with {p} arms held wide behind {p} torso.',
            's45' => 'hoisted leaning back with {p} knees tucked high and wide.',
            's46' => 'suspended hunched forward with {p} feet pulled high up behind {p} body.',
            's61', 's62', 's65' => 'suspended upright-forward with {p} arms spread and knees parted.',
            's63' => 'pitched sharply face-down in midair with {p} legs raised behind.',
            's64' => 'suspended leaned forward with {p} knees folded up high.',
            's66' => 'hoisted leaning back with {p} knees lifted high and spread wide.',
            'e1' => 'standing upright braced against the ground.',
            'e4', 'e6' => 'suspended crouched forward, reaching to tear free.',
            default => null,
        },
        'etc02' => match ($stage) {
            's1' => 'crouched huddled low to the ground.',
            's2', 's3', 's41', 's42', 's43', 's44', 's45', 's46' => 'pinned leaning backward with {p} feet braced below, {p} knees spread wide, and {p} arms pulled behind {p} back.',
            's5', 's61', 's62', 's63', 's64', 's66', 's7' => 'pinned nearly flat on {p} back with {p} arms held back and knees braced apart.',
            's65' => 'propped reclined on {p} back with {p} chest raised slightly.',
            's81', 's83', 's84' => 'reclined with {p} knees spread wide apart and {p} arms pinned back.',
            's82' => 'leaning back with both feet lifted forward and spread wide.',
            's85' => 'reclined with one leg hoisted high in the air above {p} chest.',
            's86' => 'pitched forward on {p} knees with {p} legs splayed wide behind.',
            'e1' => 'standing upright as the creature loses its hold.',
            'e4', 'e6' => 'arched back with {p} feet braced, twisting to escape.',
            'e8' => 'pinned reclined while straining against the creature.',
            default => null,
        },
        'etc07', 'etc08', 'etc09' => match ($stage) {
            's1' => match ($set) {
                'etc07' => 'lying flat on {p} back on the bedroll.',
                'etc08' => 'lying flat on {p} back on the bed.',
                default => 'lying flat on {p} back on the ground.',
            },
            's2', 's3', 's41', 's42', 's43', 's44', 's45', 's46' => 'pinned flat on {p} back with {p} arms held back at {p} sides and {p} knees parted.',
            's5' => 'propped slightly on {p} back with {p} knees pressed together.',
            's61', 's62', 's63', 's64', 's65', 's66' => 'pinned on {p} back with {p} hips tilted up and {p} knees pulled back and spread wide open.',
            default => null,
        },
        default => null,
    };

    return $clause === null ? null : awwwEstrusPoseText($clause, $forPrompt, $active);
}

function awwwEstrusBaseStage(string $stage): string
{
    return strlen($stage) === 3 && str_starts_with($stage, 's') ? substr($stage, 0, 2) : $stage;
}

// Exclude escapes, exhaustion, and both the short and long sets' climax transitions.
function awwwEstrusNextPhase(string $set, string $from, string $to): bool
{
    $first = awwwEstrusBaseStage($from);
    $climax = in_array($set, AWWW_ESTRUS_LONG_SETS, true) ? 8 : 6;
    return preg_match('/\As[1-6]\z/', $first) === 1 &&
        (int) $first[1] + 1 < $climax && awwwEstrusBaseStage($to) === 's' . ((int) $first[1] + 1);
}

function awwwEstrusPhase(mixed $set, mixed $stage, bool $forPrompt, bool $active = false): ?string
{
    if (!is_string($set) || !is_string($stage) || awwwEstrusScene("estrus_{$set}_{$stage}") !== [$set, $stage]) {
        return null;
    }

    // Estrus 0.2.5 scene names and OStim action definitions establish these phases.
    $base = awwwEstrusBaseStage($stage);
    $climax = in_array($set, AWWW_ESTRUS_LONG_SETS, true) ? 's8' : 's6';
    $summary = match ($base) {
        's1' => $forPrompt
            ? ($active ? 'It just caught you before you could get away.' : 'It caught you before you could get away.')
            : 'It caught them before they could get away.',
        's2' => $forPrompt
            ? ($active ? 'You are bound tightly and immobilized.' : 'You were bound tightly and immobilized.')
            : 'They were bound tightly and immobilized.',
        's3' => $forPrompt
            ? 'It stripped your clothes off, leaving you naked and exposed.'
            : 'It stripped their clothes off, leaving them naked.',
        's9' => $forPrompt
            ? 'It finally let up, leaving you collapsed, flushed, and exhausted afterward.'
            : 'It left them collapsed and exhausted afterward.',
        $climax => $forPrompt
            ? ($active
                ? 'The forced penetration has turned frantic and overwhelming, driving you toward climax.'
                : 'The forced penetration turned frantic and overwhelming, driving you toward climax.')
            : 'The forced vaginal penetration reached a frantic, overwhelming climax phase.',
        's4', 's6' => $forPrompt
            ? ($active
                ? 'While bound and naked, it is forcing relentless vaginal penetration on you.'
                : 'While bound and naked, it forced relentless vaginal penetration on you.')
            : 'While bound and naked, it forced relentless vaginal penetration on them.',
        's5', 's7' => $forPrompt
            ? ($active ? 'It is forcing its way deeper and more aggressively.' : 'It forced its way deeper and more aggressively.')
            : 'It forced its way deeper and more aggressively.',
        'e1', 'e4', 'e6', 'e8' => $forPrompt
            ? ($active ? 'You are struggling desperately to tear free.' : 'You struggled desperately to tear free.')
            : 'They struggled desperately to tear free.',
        'e11', 'e41', 'e61', 'e81' => $forPrompt
            ? 'You managed to tear free from its grip.'
            : 'They managed to tear free from its grip.',
        default => null,
    };
    if ($summary === null) {
        return null;
    }
    $pose = awwwEstrusPose($set, $stage, $forPrompt, $active);
    return $pose === null ? $summary : $summary . ' ' . $pose;
}

function awwwEstrusFacts(array $state, bool $forPrompt = false, bool $active = false): string
{
    $facts = [];
    $stage = $state['stage'] ?? null;
    $phase = awwwEstrusPhase($state['set'] ?? null, $stage, $forPrompt, $active);
    if ($phase !== null) {
        $facts[] = $phase;
    }
    $count = $state['count'] ?? null;
    if (is_int($count) && $count >= 0) {
        if ($forPrompt) {
            $facts[] = match (true) {
                $count === 0 => $active ? 'You are fighting not to climax.' : 'You did not climax.',
                $count === 1 => 'It forced you to climax.',
                default => 'It forced you to climax repeatedly (at least ' . $count . ' times).',
            };
        } else {
            $facts[] = match (true) {
                $count === 0 => 'They did not climax.',
                $count === 1 => 'It forced them to climax.',
                default => 'It forced them to climax at least ' . $count . ' times.',
            };
        }
    }
    if (($state['escape_started'] ?? null) === true && !in_array($stage, ['e11', 'e41', 'e61', 'e81'], true)) {
        $facts[] = $forPrompt
            ? 'You tried to break free, though how the encounter ended is uncertain.'
            : 'They tried to break free, though the outcome was uncertain.';
    }
    return $facts === [] ? '' : ' ' . implode(' ', $facts);
}

function awwwEstrusPromptSnapshot(
    #[SensitiveParameter] array $state,
    array $scope,
    int $now,
    int $activeSeconds,
    int $aftermathSeconds,
    string $npcRef,
    ?string $actorId = null
): ?array {
    $actorRef = awwwEstrusRef($npcRef);
    $storedRef = awwwEstrusRef($state['actor_ref'] ?? null);
    $owner = $state['actor_id'] ?? null;
    $bound = $owner !== null && $owner === $actorId && str_starts_with($actorRef ?? '', 'FF') &&
        str_starts_with($storedRef ?? '', 'FF');
    if ($actorRef === null || $storedRef === null || ($state['v'] ?? null) !== 2 ||
        ($owner !== null && !$bound) ||
        ($state['character'] ?? null) !== $scope['character']) {
        return null;
    }
    $matchesRef = static fn(mixed $entry): bool => $storedRef === $actorRef ||
        (($entry['registered_ref'] ?? null) === $actorRef && awwwEstrusCompatibleRefs($actorRef, $storedRef));
    $encounter = $state['active'] ?? null;
    if ($matchesRef($encounter) && ($encounter['load'] ?? null) === $scope['load'] &&
        awwwEstrusFresh($encounter, $now, $activeSeconds)) {
        return ['encounter' => $encounter, 'active' => true, 'ref' => $storedRef];
    }
    $encounter = $state['completed'] ?? null;
    if (!awwwEstrusFresh($encounter, $now, $aftermathSeconds) || (!$bound && !$matchesRef($encounter)) ||
        ((isset($encounter['registered_ref']) || (str_starts_with($actorRef, 'FF') && !$bound)) &&
            ($encounter['load'] ?? null) !== $scope['load'])) {
        return null;
    }
    return ['encounter' => $encounter, 'active' => false, 'ref' => $bound ? $actorRef : $storedRef];
}

function awwwEstrusPrompt(
    #[SensitiveParameter] array $state,
    array $scope,
    int $now,
    int $activeSeconds,
    int $aftermathSeconds,
    string $npcRef,
    ?string $actorMark = null,
    ?string $actorId = null,
    ?int $gamets = null
): string {
    $snapshot = awwwEstrusPromptSnapshot($state, $scope, $now, $activeSeconds, $aftermathSeconds, $npcRef, $actorId);
    if ($snapshot === null) {
        return '';
    }
    $encounter = $snapshot['encounter'];
    if (isset($encounter['registered_ref']) &&
        ($actorMark !== ($encounter['id'] ?? null) || $gamets === null || ($encounter['gamets'] ?? PHP_INT_MAX) > $gamets)) {
        return '';
    }
    if (str_starts_with($snapshot['ref'], 'FF')) {
        $owner = $state['actor_id'] ?? null;
        if ($owner !== $actorId ||
            (($owner === null || $snapshot['active'] || $actorMark !== null) && $actorMark !== ($encounter['id'] ?? null)) ||
            ($actorId !== null && ($gamets === null || ($encounter['gamets'] ?? PHP_INT_MAX) > $gamets))) {
            return '';
        }
    }
    $reaction = $snapshot['active'] && ($encounter['count'] ?? 0) > 0
        ? ' Any involuntary cry goes into the air and has no addressee. Reply normally if someone speaks to you.'
        : '';
    return awwwEstrusEncounterPrompt($encounter, $snapshot['active']) . "\n" .
        'You do not know who conjured or triggered this unless you witnessed it yourself. React in character to what is physically happening to you.' .
        $reaction;
}

function awwwEstrusFresh(mixed $state, int $now, int $seconds): bool
{
    $stamp = $state['at'] ?? null;
    return is_int($stamp) && $stamp <= $now && $now - $stamp < $seconds;
}

function awwwEstrusSettingsTableExists(object $db): ?bool
{
    $row = $db->fetchOne("SELECT (to_regclass('chim_meta.settings') IS NOT NULL)::text AS present");
    return match ($row['present'] ?? null) {
        'true' => true,
        'false' => false,
        default => null,
    };
}

function awwwEstrusLegacyModePredicate(bool $settingsPresent): string
{
    // The absent-table variant also checks for concurrent schema creation.
    return $settingsPresent
        ? "COALESCE((SELECT value FROM chim_meta.settings WHERE key = 'PLAYTHROUGH_AUTO_SWITCH'), 'false') = 'false'"
        : "to_regclass('chim_meta.settings') IS NULL";
}

function awwwEstrusCurrentScope(object $db, mixed $requestTs = null): ?array
{
    $lease = $GLOBALS['ptr_runtime_lease'] ?? null;
    $header = $_SERVER['HTTP_X_CHIM_PLAYTHROUGH'] ?? null;
    if (!is_resource($lease) || !is_string($header) || $header === '') {
        return null;
    }
    $settingsPresent = awwwEstrusSettingsTableExists($db);
    if ($settingsPresent === null) {
        return null;
    }
    if ($header === 'legacy') {
        $mode = awwwEstrusLegacyModePredicate($settingsPresent);
        $row = $db->fetchOne(<<<SQL
            SELECT rowid::text AS init_id, ts::text AS init_ts
            FROM public.eventlog WHERE type = 'init' AND ($mode)
            ORDER BY rowid DESC LIMIT 1
            SQL);
        return awwwEstrusScope($row, $header, $lease, $requestTs);
    }
    if (!$settingsPresent) {
        return null;
    }
    $row = $db->fetchOne(<<<'SQL'
        SELECT
            (SELECT value FROM chim_meta.settings WHERE key = 'PLAYTHROUGH_AUTO_SWITCH') AS mode,
            (SELECT value FROM chim_meta.settings WHERE key = 'PLAYTHROUGH_SESSION') AS session,
            (SELECT value FROM public.core_player WHERE id = 'playthrough_id') AS character
        SQL);
    return awwwEstrusScope($row, $header, $lease);
}

function awwwEstrusNpc(object $db, #[SensitiveParameter] string $name): array
{
    return $db->fetchOne(<<<'SQL'
        WITH named AS (
            SELECT id, npc_name, refid, profile_id, plugin_extended_data
            FROM public.core_npc_master
            WHERE npc_name = $1
            LIMIT 2
        )
        SELECT npc.id, npc.npc_name, npc.refid, (npc.plugin_extended_data -> 'awww_estrus')::text AS state,
               (npc.plugin_extended_data -> 'awww_actor_identity')::text AS identity,
               (npc.plugin_extended_data -> 'awww_ff_touch')::text AS touch
        FROM named npc
        JOIN public.core_profiles profile ON profile.id = npc.profile_id
        WHERE (SELECT count(*) FROM named) = 1
        SQL, [$name]);
}

function awwwEstrusDecodeState(?string $state): array
{
    $decoded = $state === null ? null : json_decode($state, true, 8);
    return is_array($decoded) && ($decoded['v'] ?? null) === 2 ? $decoded : [];
}

function awwwEstrusCommit(
    object $db,
    #[SensitiveParameter] array $npc,
    #[SensitiveParameter] array $next,
    ?int $initId = null
): ?string {
    $parameters = [json_encode($next, JSON_THROW_ON_ERROR), $npc['id'], $npc['npc_name'], $npc['refid'], $npc['state']];
    $loadGuard = '';
    if ($initId !== null) {
        $settingsPresent = awwwEstrusSettingsTableExists($db);
        if ($settingsPresent === null) {
            return null;
        }
        $mode = awwwEstrusLegacyModePredicate($settingsPresent);
        $loadGuard = <<<SQL
            AND \$6::bigint = (SELECT rowid FROM public.eventlog WHERE type = 'init' ORDER BY rowid DESC LIMIT 1)
            AND ($mode)
            SQL;
        $parameters[] = $initId;
    }

    $identityGuard = '';
    if (str_starts_with(awwwEstrusRef($npc['refid'] ?? null) ?? '', 'FF')) {
        $parameters[] = $npc['identity'] ?? null;
        $identityGuard = "AND (plugin_extended_data -> 'awww_actor_identity') IS NOT DISTINCT FROM " . '$' . count($parameters) . '::jsonb';
    }
    $row = $db->fetchOne(<<<SQL
        WITH changed AS (
            UPDATE public.core_npc_master
            SET plugin_extended_data = jsonb_set(COALESCE(plugin_extended_data, '{}'::jsonb), '{awww_estrus}', \$1::jsonb)
            WHERE id = \$2 AND npc_name = \$3 AND refid = \$4
                AND (plugin_extended_data -> 'awww_estrus') IS NOT DISTINCT FROM \$5::jsonb
                $loadGuard $identityGuard
            RETURNING id
        )
        SELECT CASE WHEN EXISTS (SELECT 1 FROM changed) THEN 'applied' ELSE 'conflict' END AS outcome
        SQL, $parameters);
    return $row['outcome'] ?? null;
}

function awwwEstrusSource(mixed $set): ?string
{
    return match ($set) {
        'tentacle01', 'tentacle02' => 'conjured tentacles',
        'machine01', 'machine02' => 'a Dwemer contraption',
        'etc01', 'etc02' => 'a monstrous creature',
        'etc07' => 'a monstrous creature on a bedroll',
        'etc08' => 'a monstrous creature on a bed',
        'etc09' => 'a living ooze',
        default => null,
    };
}

function awwwEstrusHistory(string $name, array $state): string
{
    $source = awwwEstrusSource($state['set'] ?? null);
    $kind = $source === null ? '' : " with $source";
    return $name . "'s encounter" . $kind . ' ended.' . awwwEstrusFacts($state, false, false);
}

function awwwEstrusHandle(
    object $db,
    array $scope,
    #[SensitiveParameter] array $event,
    int $now,
    Closure $writeHistory
): void {
    $actorRef = sprintf('%08X', $event['formid'] & 0xffffffff);
    $dynamic = str_starts_with($actorRef, 'FF');
    for ($attempt = 0; $attempt < 2; $attempt++) {
        unset($event['registered_ref']);
        $npc = awwwEstrusNpc($db, $event['name']);
        $registered = awwwEstrusRef($npc['refid'] ?? null);
        if (($npc['npc_name'] ?? null) !== $event['name'] || $registered === null) {
            return;
        }
        $state = awwwEstrusDecodeState($npc['state']);
        if ($registered !== $actorRef) {
            if ($event['v'] !== 3 || !awwwEstrusCompatibleRefs($registered, $actorRef)) {
                return;
            }
            if ($event['kind'] === 'start') {
                $event['registered_ref'] = $registered;
            } elseif ($event['kind'] !== 'proof' &&
                (($state['actor_ref'] ?? null) !== $actorRef ||
                    ($state['active']['registered_ref'] ?? null) !== $registered)) {
                return;
            }
        }
        $npcId = (int) $npc['id'];
        $bound = $dynamic ? awwwActorBound(awwwActorState($npc['identity'] ?? null), $scope, $npcId) : null;
        if ($bound !== null && $bound !== ($event['actor_id'] ?? null)) {
            return;
        }
        if ($event['kind'] === 'proof') {
            awwwEstrusAcceptProof($event['challenge'], $event['name'], $actorRef, $scope, $event['encounter_id'], $bound, $npcId);
            return;
        }
        if ($bound === null) {
            unset($event['actor_id']);
        }
        $next = awwwEstrusAdvance($state, $scope, $event, $now);
        if ($next === null) {
            return;
        }
        $initId = $scope['init_id'] ?? null;
        if ($event['kind'] === 'end' && $registered !== $actorRef) {
            // Keep the encounter private until the actor can be verified at the point of use.
            $next['completed']['history_claimed'] = false;
        }
        $outcome = awwwEstrusCommit($db, $npc, $next, $initId);
        if ($outcome === 'conflict') {
            continue;
        }
        if ($outcome !== 'applied') {
            error_log('awww_bridge estrus_write_unconfirmed');
        } elseif ($event['kind'] === 'end' && !$dynamic && $registered === $actorRef) {
            if ($initId !== null && awwwEstrusCurrentScope($db, (string) $event['ts']) !== $scope) {
                return;
            }
            $name = $npc['npc_name'];
            $sentence = awwwEstrusHistory($name, $next['completed']);
            try {
                if ($writeHistory(['infoaction', $event['ts'], $event['gamets'], $sentence], "|$name|", true) > 0) {
                    return;
                }
            } catch (Throwable) {
                // The committed claim prevents duplicate history attempts after an uncertain outcome.
            }
            error_log('awww_bridge estrus_history_unconfirmed');
        }
        return;
    }
}

function awwwEstrusEnabled(): bool
{
    return chimGetGeneralSettingBool('awww_bridge_estrus_enabled', false);
}

function awwwEstrusReactionChance(): int
{
    $chance = chimGetGeneralSettingInt('awww_bridge_estrus_reaction_chance', 60);
    return $chance >= 0 && $chance <= 100 ? $chance : 60;
}

function awwwEstrusDuration(string $name, int $default): int
{
    $seconds = chimGetGeneralSettingInt('awww_bridge_estrus_' . $name . '_seconds', $default);
    return $seconds >= 1 && $seconds <= AWWW_ESTRUS_MAX_SECONDS ? $seconds : $default;
}
