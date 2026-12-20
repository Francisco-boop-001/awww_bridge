<?php
declare(strict_types=1);

require_once __DIR__ . '/estrus_cry.php';

const AWWW_ESTRUS_REACTION_EVENT = 'ext_awww_estrus_reaction';

// A targeted stream has a CHIM location and player prefix. None of that is dialogue.
// The passive envelope makes older Awww! servers silently discard this extension.
function awwwEstrusReactionParse(#[SensitiveParameter] mixed $body): ?array
{
    if (!is_string($body) || strlen($body) > 768 ||
        !preg_match('/\A(?:\(Context[^)]*\)\s*[^:]+:)?awww_suggestion@([1-9]\d{0,9}-[1-9]\d{0,9})@(-?\d{1,10})@([1-9]\d{0,9})@(\d{1,10})@([a-z0-9_]{1,48})@(entry|hold)@(.+)\z/i', trim($body), $m)) {
        return null;
    }
    $form = (int) $m[2];
    $scene = awwwEstrusScene($m[5]);
    if ($form === 0 || $form < -2147483648 || $form > 2147483647 || !$scene || !awwwEstrusName($m[7])) {
        return null;
    }
    return ['id' => $m[1], 'ref' => sprintf('%08X', $form & 0xffffffff), 'seq' => (int) $m[3],
        'count' => (int) $m[4], 'set' => $scene[0], 'stage' => $scene[1], 'hold' => strtolower($m[6]) === 'hold', 'name' => $m[7]];
}

function awwwEstrusReactionSlot(array $active, bool $hold, int $now, int $cooldown): ?string
{
    $set = $active['set'] ?? '';
    $stage = $active['stage'] ?? '';
    $phase = awwwEstrusBaseStage($stage);
    $climax = in_array($set, AWWW_ESTRUS_LONG_SETS, true) ? 's8' : 's6';
    $age = $now - ($active['phase_at'] ?? 0);
    // Papyrus timers pause in menus. A later hold still needs a recent observation.
    $sampleAge = $now - ($active['at'] ?? $active['phase_at'] ?? 0);
    $slot = $phase . ($hold ? '_hold' : '');
    if (awwwEstrusScene("estrus_{$set}_{$stage}") !== [$set, $stage] || $phase === $climax ||
        isset($active['reactions'][$slot]) ||
        (isset($active['reaction_at']) && $now - $active['reaction_at'] < $cooldown) ||
        ($hold ? (!in_array($phase, ['s4', 's6'], true) || $age < 30 || $age > 120 ||
            $sampleAge < 0 || $sampleAge > 45) : ($age < 0 || $age > 8))) {
        return null;
    }
    $count = $active['count'] ?? 0;
    if ($count > 0 && (!awwwEstrusCryWasClaimed($active, $count) ||
        $now - ($active['count_at'] ?? $now) <= AWWW_ESTRUS_CRY_MAX_AGE_SECONDS)) {
        return null;
    }
    return $slot;
}

function awwwEstrusReactionWins(int $chance, int $roll): bool
{
    return $roll <= $chance;
}

function awwwEstrusReactionTimely(array $active, array $offer, int $now): bool
{
    $age = $now - ($active['reaction_at'] ?? 0);
    if (!isset($active['reaction_id']) || $active['reaction_id'] !== $offer['reaction_id'] || $age < 0 || $age > 20) {
        return false;
    }
    $stage = $active['stage'] ?? '';
    if (awwwEstrusBaseStage($stage) === awwwEstrusBaseStage($offer['stage'])) {
        return true;
    }
    $sinceStep = $now - ($active['phase_at'] ?? 0);
    return $sinceStep >= 0 && $sinceStep <= 10 && awwwEstrusNextPhase($active['set'], $offer['stage'], $stage);
}

// Check the same live row that owns this encounter. A delayed offer cannot switch
// speakers, follow a reload, spend a cry, or use the completed encounter.
function awwwEstrusReactionView(object $db, array $offer, bool $sending = false): ?array
{
    $name = $offer['name'];
    if (connection_aborted() || !chimInteractionAllowed() || !awwwEstrusEnabled() || !awwwEstrusCryIdle() ||
        ($_GET['profile'] ?? null) !== md5($name) || awwwEstrusCurrentScope($db, $offer['ts']) !== $offer['scope']) {
        return null;
    }
    $npc = awwwEstrusNpc($db, $name);
    $view = awwwEstrusCrySnapshot($npc, $offer['scope'], $name);
    if (empty($view['active']) || (isset($offer['key']) && $view['key'] !== $offer['key'])) {
        return null;
    }
    $active = $view['encounter'];
    if ($view['ref'] !== $offer['ref'] || $active['id'] !== $offer['id'] || $active['set'] !== $offer['set'] ||
        ($active['count'] ?? null) !== $offer['count'] || ($active['started_ts'] ?? PHP_INT_MAX) > (int) $offer['ts']) {
        return null;
    }
    if ($sending) {
        return awwwEstrusReactionTimely($active, $offer, time()) ? $view + ['npc' => $npc] : null;
    }
    if ($active['seq'] !== $offer['seq'] || $active['stage'] !== $offer['stage'] || $active['gamets'] > $offer['gamets']) {
        return null;
    }
    $slot = awwwEstrusReactionSlot($active, $offer['hold'], time(),
        awwwEstrusDuration('reaction_cooldown', AWWW_ESTRUS_REACTION_COOLDOWN));
    return $slot === null ? null : $view + ['npc' => $npc, 'slot' => $slot];
}

function awwwEstrusPrepareReaction(object $db, array $request, array $offer): ?array
{
    $chance = awwwEstrusReactionChance();
    $gamets = awwwEstrusTimestamp($request[2] ?? null, 5);
    if (!$chance || $gamets === null || awwwEstrusTimestamp($request[1] ?? null, 1) === null ||
        ($_GET['profile'] ?? null) !== md5($offer['name'])) {
        return null;
    }
    $scope = awwwEstrusCurrentScope($db, $request[1]);
    if ($scope === null) {
        return null;
    }
    $offer += ['scope' => $scope, 'ts' => $request[1], 'gamets' => $gamets];
    $view = awwwEstrusReactionView($db, $offer);
    if ($view === null) {
        return null;
    }
    $offer['key'] = $view['key'];
    [$npcId, $ref, $mark, $actorId] = $view['key'];
    // Never hold MAIN through a round-trip to Papyrus. Passive proof and count
    // samples must be able to arrive even when another request is speaking.
    if ((str_starts_with($ref, 'FF') || isset($view['encounter']['registered_ref'])) &&
        !awwwEstrusRequestProof($offer['name'], $ref, $scope, $mark, $actorId, $npcId)) {
        return null;
    }
    // Serialize only optional generations for the lifetime of this request.
    // Ordinary dialogue and cries never acquire this semaphore.
    $skip = static fn(): bool => false;
    if (!SemaphoreWait('AWWW_ESTRUS_REACTION', 0, 1, $skip) || !SemaphoreWait('MAIN', 0, 1, $skip)) {
        return null;
    }
    $view = awwwEstrusReactionView($db, $offer);
    if ($view === null) {
        return null;
    }
    $state = $view['state'];
    $state['active']['reactions'][$view['slot']] = true;
    $speak = awwwEstrusReactionWins($chance, random_int(1, 100));
    if ($speak) {
        $state['active']['reaction_at'] = time();
        $state['active']['reaction_id'] = $offer['reaction_id'] = bin2hex(random_bytes(8));
    }
    // A losing roll still consumes this opportunity. On any concurrent update
    // yield without retrying, particularly to a passive count or terminal.
    if (awwwEstrusCommit($db, $view['npc'], $state, $scope['init_id'] ?? null) !== 'applied' || !$speak) {
        return null;
    }
    $offer['recent'] = awwwEstrusRecentSignatures($view['encounter']);
    return $offer;
}

function awwwEstrusReactionCurrent(array $offer): bool
{
    try {
        return ($GLOBALS['HERIKA_NAME'] ?? null) === $offer['name'] &&
            awwwEstrusReactionView($GLOBALS['db'], $offer, true) !== null;
    } catch (Throwable) {
        return false;
    }
}

function awwwEstrusReactionText(string $text, string $player): bool
{
    return trim($text) !== '' && strlen($text) <= 180 && preg_match_all('/\S+/u', $text) <= 18 &&
        preg_match_all('/[.!?]+\s+\p{L}/u', $text) <= 1 &&
        ($player === '' || stripos($text, $player) === false) &&
        preg_match('/[\r\n|\/]|\b(?:you|your|yours|yourself|help me|save me|dragonborn)\b/iu', $text) === 0;
}

// Reserve the wording only when the final speech frame wins MAIN. A concurrent
// count, replacement, or changed encounter wins over this optional line.
function awwwEstrusDeliverReaction(array $offer, string $line, string $spoken): bool
{
    try {
        if (($GLOBALS['HERIKA_NAME'] ?? null) !== $offer['name']) {
            return false;
        }
        $db = $GLOBALS['db'];
        $view = awwwEstrusReactionView($db, $offer, true);
        if ($view === null) {
            return false;
        }
        $state = $view['state'];
        $recent = awwwEstrusRecentSignatures($state['active']);
        $signatures = [];
        foreach (array_unique([$line, $spoken]) as $text) {
            if ($text === '') {
                continue;
            }
            if (awwwEstrusRepeated($text, $recent)) {
                return false;
            }
            $signatures[] = awwwEstrusReactionSignature($text);
        }
        $state['active']['recent_reactions'][] = $signatures;
        $state['active']['recent_reactions'] = array_slice($state['active']['recent_reactions'], -3);
        // The write can block. A new cry, deadline or actor change must still win.
        return awwwEstrusCommit($db, $view['npc'], $state, $offer['scope']['init_id'] ?? null) === 'applied' &&
            awwwEstrusReactionCurrent($offer) && awwwEstrusCryIdle();
    } catch (Throwable) {
        return false;
    }
}

function awwwEstrusReactionWire(string $name, string $player, Closure $current): Closure
{
    return awwwEstrusSpeechWire($name, static fn(string $line, string $phonetic): bool =>
        awwwEstrusReactionText($line, $player) && ($phonetic === '' || awwwEstrusReactionText($phonetic, $player)) &&
        $current($line, $phonetic));
}
