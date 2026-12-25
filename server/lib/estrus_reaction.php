<?php
declare(strict_types=1);

require_once __DIR__ . '/estrus_cry.php';

const AWWW_ESTRUS_REACTION_EVENT = 'ext_awww_estrus_reaction';

// A targeted stream has a CHIM location and player prefix. None of that is dialogue.
// The passive envelope makes older Awww! servers silently discard this extension.
function awwwEstrusReactionParse(#[SensitiveParameter] mixed $body): ?array
{
    if (!is_string($body) || strlen($body) > 768 ||
        !preg_match('/\A(?:\(Context[^)]*\)\s*[^:]+:)?awww_suggestion@([1-9]\d{0,9}-[1-9]\d{0,9})@(-?\d{1,10})@([1-9]\d{0,9})@(\d{1,10})@([a-z0-9_]{1,48})@(entry|retry|hold|cry)@(.+)\z/i', trim($body), $m)) {
        return null;
    }
    $form = (int) $m[2];
    $scene = awwwEstrusScene($m[5]);
    if ($form === 0 || $form < -2147483648 || $form > 2147483647 || !$scene || !awwwEstrusName($m[7])) {
        return null;
    }
    return ['id' => $m[1], 'ref' => sprintf('%08X', $form & 0xffffffff), 'seq' => (int) $m[3],
        'count' => (int) $m[4], 'set' => $scene[0], 'stage' => $scene[1], 'hold' => strtolower($m[6]) === 'hold',
        'retry' => strtolower($m[6]) === 'retry', 'cry' => strtolower($m[6]) === 'cry', 'name' => $m[7]];
}

function awwwEstrusDeferredSlot(array $active, int $now): ?string
{
    $pending = $active['deferred'] ?? null;
    $phase = awwwEstrusBaseStage($active['stage'] ?? '');
    if (($pending['until'] ?? 0) < $now ||
        !in_array($pending['slot'] ?? null, [$phase, $phase . '_hold'], true)) {
        return null;
    }
    return $pending['slot'];
}

function awwwEstrusReactionSlot(array $active, bool $hold, int $now, int $cooldown, bool $retry = false): ?string
{
    $set = $active['set'] ?? '';
    $stage = $active['stage'] ?? '';
    $phase = awwwEstrusBaseStage($stage);
    $age = $now - ($active['phase_at'] ?? 0);
    $sampleAge = $now - ($active['at'] ?? $active['phase_at'] ?? 0);
    if (awwwEstrusScene("estrus_{$set}_{$stage}") !== [$set, $stage] || $phase === 's8' ||
        $age < 0 || $sampleAge < 0 || $sampleAge > 45 ||
        (isset($active['reaction_at']) && $now - $active['reaction_at'] < $cooldown)) {
        return null;
    }
    // The count ticket covers synthesis after the ingress signal clears.
    // Mute or a missing callback must not silence the rest of the encounter.
    $count = $active['count'] ?? 0;
    $quiet = awwwEstrusCryWasClaimed($active, $count) ? 5 : AWWW_ESTRUS_CRY_MAX_AGE_SECONDS;
    if ($count > 0 && $now - ($active['count_at'] ?? $now) <= $quiet) {
        return null;
    }

    if ($hold) {
        if (!in_array($phase, ['s4', 's6'], true) || $age < 30) {
            return null;
        }
    } elseif (($phase === 's6' && !in_array($set, AWWW_ESTRUS_LONG_SETS, true)) ||
        $age > ($retry ? 20 : 8)) {
        return null;
    }
    $deferred = awwwEstrusDeferredSlot($active, $now);
    if ($deferred !== null) {
        return $deferred;
    }
    $slot = $phase . ($hold ? '_hold' : '');
    $last = $active['reactions'][$slot] ?? null;
    // A timer can probe for an idle gap. A losing roll still spends this window.
    if ($last !== null && (!$hold || !is_int($last) || $now - $last < 30 ||
        ($active['seq'] ?? 0) <= ($active['hold_seq'] ?? 0))) {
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
    if (!isset($active['reaction_id']) || $active['reaction_id'] !== $offer['reaction_id'] || $age < 0 || $age > AWWW_ESTRUS_REACTION_LIFETIME) {
        return false;
    }
    $stage = $active['stage'] ?? '';
    if (awwwEstrusBaseStage($stage) === awwwEstrusBaseStage($offer['stage'])) {
        return true;
    }
    $sinceStep = $now - ($active['phase_at'] ?? 0);
    return empty($offer['deferred']) && $sinceStep >= 0 && $sinceStep <= AWWW_ESTRUS_STEP_GRACE &&
        awwwEstrusNextPhase($active['set'], $offer['stage'], $stage);
}

// Check the same live row that owns this encounter. A delayed offer cannot switch
// speakers, follow a reload, spend a cry, or use the completed encounter.
function awwwEstrusReactionView(object $db, array $offer, bool $sending = false): ?array
{
    $name = $offer['name'];
    if (connection_aborted() || !chimInteractionAllowed() || !awwwEstrusEnabled() || !awwwEstrusCryIdle() ||
        ($sending && awwwEstrusReactionChance() === 0) ||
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
    if ($offer['count'] > 0 && awwwEstrusCryFresh($active, time()) &&
        awwwEstrusVoiceBusy($db, awwwEstrusVoiceGroup($offer['scope'], $view['key']), $offer['count'])) {
        return null;
    }
    if ($sending) {
        return awwwEstrusReactionTimely($active, $offer, time()) ? $view + ['npc' => $npc] : null;
    }
    if ($active['seq'] !== $offer['seq'] || $active['stage'] !== $offer['stage'] || $active['gamets'] > $offer['gamets']) {
        return null;
    }
    // A canceled or expired generation can still be waiting on its provider.
    // Respect only a live worker whose original line could still be spoken.
    $id = $active['reaction_id'] ?? null;
    if (is_string($id) && isset($active['reaction_origin']) &&
        awwwEstrusReactionTimely($active, $active['reaction_origin'] + ['reaction_id' => $id], time()) &&
        awwwEstrusVoiceBusy($db, 'awww-reaction:' . $id, 0)) {
        return null;
    }
    $slot = awwwEstrusReactionSlot($active, $offer['hold'], time(),
        awwwEstrusDuration('reaction_cooldown', AWWW_ESTRUS_REACTION_COOLDOWN), $offer['retry'] ?? false);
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
    // Serialize admission under MAIN. The token ticket below covers
    // generation after prerequest releases MAIN, including short holds.
    if (!SemaphoreWait('MAIN', 0, 1, static fn(): bool => false)) {
        return null;
    }
    $view = awwwEstrusReactionView($db, $offer);
    if ($view === null) {
        return null;
    }
    $state = $view['state'];
    $now = time();
    $slot = $view['slot'];
    $deferred = awwwEstrusDeferredSlot($state['active'], $now) === $slot;
    unset($state['active']['deferred'], $state['active']['reaction_slot'], $state['active']['interrupted']);
    $state['active']['reactions'][$slot] = $offer['hold'] ? $now : true;
    if ($offer['hold']) {
        $state['active']['hold_seq'] = $offer['seq'];
        $state['active']['reactions'][awwwEstrusBaseStage($offer['stage']) . '_hold'] = $now;
    }
    $speak = $deferred || awwwEstrusReactionWins($chance, random_int(1, 100));
    if ($speak) {
        if (!$deferred) {
            $state['active']['reaction_slot'] = $slot;
        }
        $state['active']['reaction_at'] = $now;
        $state['active']['reaction_id'] = $offer['reaction_id'] = bin2hex(random_bytes(8));
        $state['active']['reaction_origin'] = ['stage' => $offer['stage'], 'deferred' => $deferred];
        if (!awwwEstrusVoiceTicket($db, 'awww-reaction:' . $offer['reaction_id'], 0)) {
            return null;
        }
    }
    // A losing roll still consumes this opportunity. On any concurrent update
    // yield without retrying, particularly to a passive count or terminal.
    if (awwwEstrusCommit($db, $view['npc'], $state, $scope['init_id'] ?? null) !== 'applied' || !$speak) {
        return null;
    }
    // A full model turn can exceed a complete gap between consecutive
    // counts. Keep normal dialogue for entries and for quieter holds.
    $offer['quick'] = $offer['hold'] && $offer['count'] > 0 &&
        $now - ($view['encounter']['count_at'] ?? 0) <= 30;
    $offer['deferred'] = $deferred;
    $offer['recent'] = awwwEstrusRecentSignatures($view['encounter']);
    return $offer;
}

// A normal turn may acquire MAIN after the offer, or a cry may arrive during
// voice synthesis. Do not keep the old words or wait behind either speaker.
function awwwEstrusDeferReaction(array $offer, ?array $prior = null): void
{
    if (!empty($offer['deferred'])) {
        return;
    }
    try {
        $db = $GLOBALS['db'];
        $name = $offer['name'];
        if (awwwEstrusCurrentScope($db, $offer['ts']) !== $offer['scope']) {
            return;
        }
        $npc = awwwEstrusNpc($db, $name);
        $view = awwwEstrusCrySnapshot($npc, $offer['scope'], $name);
        if (empty($view['active']) || $view['key'] !== $offer['key']) {
            return;
        }
        $state = $view['state'];
        if (!awwwEstrusReturnOpportunity($state['active'], $offer['reaction_id'], time())) {
            return;
        }
        if ($prior !== null) {
            // A cry won while the final write was in progress. Only this token's
            // own reservation can be rolled back, including an evicted oldest line.
            $state['active']['recent_reactions'] = $prior;
        }
        awwwEstrusCommit($db, $npc, $state, $offer['scope']['init_id'] ?? null);
    } catch (Throwable) {
        // Optional speech can expire without affecting a pending count or cry.
    }
}

function awwwEstrusReactionCurrent(array $offer, bool $defer = true): bool
{
    try {
        if (($GLOBALS['HERIKA_NAME'] ?? null) !== $offer['name']) {
            return false;
        }
        $current = awwwEstrusReactionView($GLOBALS['db'], $offer, true) !== null;
        if (!$current && $defer && !connection_aborted() && chimInteractionAllowed()) {
            awwwEstrusDeferReaction($offer);
        }
        return $current;
    } catch (Throwable) {
        return false;
    }
}

function awwwEstrusReactionText(string $text, string $player): bool
{
    if (strlen($text) > 180 || preg_match_all('/\p{L}+/u', $text, $words) < 2) {
        return false;
    }
    // Screen individual tokens so punctuation and extra breaths cannot turn
    // a vocalization into a stage comment. Keep words such as "hand" intact.
    $spoken = array_filter($words[0], static fn(string $word): bool =>
        !preg_match('/\A(?:[ah]+|[oh]+|[uh]+|[mnhg]+|g+a+h*|u+g+h+|o+w+|o+o+f+|e+h+)\z/iD', $word));
    return $spoken !== [] && preg_match_all('/\S+/u', $text) <= 18 &&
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
            awwwEstrusDeferReaction($offer);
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
        $prior = $state['active']['recent_reactions'] ?? [];
        $state['active']['recent_reactions'][] = $signatures;
        $state['active']['recent_reactions'] = array_slice($state['active']['recent_reactions'], -3);
        // The write can block. A new cry, deadline or actor change must still win.
        $result = awwwEstrusCommit($db, $view['npc'], $state, $offer['scope']['init_id'] ?? null);
        if ($result === 'applied' && awwwEstrusReactionCurrent($offer, false) && awwwEstrusCryIdle()) {
            return true;
        }
        if ($result === 'applied' || $result === 'conflict') {
            awwwEstrusDeferReaction($offer, $result === 'applied' ? $prior : null);
        }
        return false;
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
