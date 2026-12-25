<?php
declare(strict_types=1);

// The CHIM (Legacy) bridge's Estrus wording and timing rules, copied verbatim, function by function, from server/lib/
// (estrus.php, estrus_cry.php, estrus_reaction.php and estrus_voice.php) of the CHIM (Legacy) bridge 0.1.0-dev.23, so the
// prompt lines, history line, cry checks and reaction windows match. Only pure functions are copied; comments inside them
// still describe the CHIM (Legacy) transport. The CHIM transport is src/AwwwEstrus.php.

// ----- From server/lib/estrus.php -----

const AWWW_ESTRUS_ACTIVE_SECONDS = 300;

const AWWW_ESTRUS_AFTERMATH_SECONDS = 1800;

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

function awwwEstrusFresh(mixed $state, int $now, int $seconds): bool
{
    $stamp = $state['at'] ?? null;
    return is_int($stamp) && $stamp <= $now && $now - $stamp < $seconds;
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

// ----- From server/lib/estrus_cry.php -----

function awwwEstrusCryWasClaimed(array $encounter, int $count): bool
{
    // A resumed worker must never speak behind a newer claim, including
    // encounters upgraded from versions that allowed holes in the ledger.
    return $count <= max($encounter['cry_count'] ?? 0, $encounter['cry_floor'] ?? 0) ||
        in_array($count, $encounter['cry_claims'] ?? [], true);
}

// ----- From server/lib/estrus_reaction.php -----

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

// ----- From server/lib/estrus_voice.php -----

// These are acting directions, never scripted dialogue. Keep the physical facts in awwwEstrusPhase.
function awwwEstrusReactionDirection(string $stage, bool $hold): string
{
    $phase = awwwEstrusBaseStage($stage);
    if ($hold && $phase === 's4') {
        return 'Let the initial resistance turn into a moment of concentration. Try to steady yourself.';
    }
    if ($hold && $phase === 's6') {
        return 'Let fatigue show in a broken thought, without repeating an earlier plea.';
    }
    return match ($phase) {
        's1' => 'Let sudden surprise interrupt a thought.',
        's2' => 'Show the frustration of discovering how little you can move.',
        's3' => 'Let a flash of indignation or vulnerability come through.',
        's4' => 'Channel the strain into a flicker of defiance.',
        's5' => 'Let a moment of alarm break through your composure.',
        's6' => 'Draw on a private source of courage as your strength wears thin.',
        's7' => 'Convey how hard it is to hold on to a coherent thought.',
        's9' => 'Let the exhaustion register in a quiet, unfinished thought.',
        'e1', 'e4', 'e6', 'e8' => 'Let a sudden chance to escape sharpen your resolve.',
        'e11', 'e41', 'e61', 'e81' => 'Let the first instant of freedom bring relief or disbelief.',
        default => '',
    };
}

// Fingerprint words without storing generated dialogue in the encounter.
function awwwEstrusReactionSignature(#[SensitiveParameter] string $text): array
{
    preg_match_all('/[\p{L}\p{N}]+/u', mb_strtolower($text, 'UTF-8'), $matches);
    return array_map(static fn(string $word): string => substr(hash('sha256', $word), 0, 16),
        array_slice($matches[0], 0, 36));
}

// Keep subtitle and alternate voice together so both expire after three lines.
function awwwEstrusRecentSignatures(array $active): array
{
    $recent = array_slice($active['recent_reactions'] ?? [], -3);
    return array_merge(...$recent);
}

function awwwEstrusRepeated(#[SensitiveParameter] string $text, array $recent, bool $cry = false): bool
{
    $words = awwwEstrusReactionSignature($text);
    if (!$words) {
        return true;
    }
    $common = awwwEstrusReactionSignature('the a an it is was are this that my I am and to of in on me for no not again' .
        ($cry ? ' ah hah oh ohh ooh aah huh ugh ngh' : ''));
    $content = static fn(array $tokens): array => array_values(array_unique(array_diff($tokens, $common)));
    $current = $content($words);
    foreach ($recent as $past) {
        if ($past === $words) {
            return true;
        }
        $other = $content($past);
        // A single word can be the whole exclamation once breaths and filler are gone.
        if ($cry && $current !== [] && $current === $other) {
            return true;
        }
        $shared = count(array_intersect($current, $other));
        if ($shared >= 2 && 2 * $shared >= min(count($current), count($other))) {
            return true;
        }
        // Also catch a borrowed run of four words within a longer, otherwise different sentence.
        $previous = implode(' ', $past);
        for ($i = 3; $i < count($words); ++$i) {
            if (str_contains($previous, implode(' ', array_slice($words, $i - 3, 4)))) {
                return true;
            }
        }
    }
    return false;
}

function awwwEstrusCryDirection(array $prepared): string
{
    $directions = [
        'Let surprise cut a thought short.',
        'Try to keep your composure until the last word.',
        'Speak plainly in a sudden burst.',
        'Let a few quiet words slip out.',
        'Start in disbelief and catch your breath.',
        'Give a sharp, startled exclamation.',
    ];
    $offset = crc32($prepared['key'][2]) + $prepared['count'];
    return $directions[$offset % count($directions)];
}

// If the model echoes itself, keep a spoken beat without a second provider call.
// Skip recent alternatives and any that would address a named listener.
function awwwEstrusCryLine(array $prepared, #[SensitiveParameter] string $line, array $names): string
{
    if (!awwwEstrusCryWords($line, $names)) {
        return awwwEstrusCrySound($prepared, $line);
    }
    $recent = $prepared['recent'] ?? [];
    if (!awwwEstrusRepeated($line, $recent, true)) {
        return $line;
    }
    return awwwEstrusQuickCry($prepared, $names);
}

// No connector round trip. Rotate across the bank at a speaker-specific
// stride so consecutive counts do not always follow the same script.
function awwwEstrusQuickCry(array $prepared, array $names): string
{
    $choices = [
        'Oh, mercy!', 'What a shock!', 'By the gods!', 'I can hardly breathe!',
        'Oh, heavens!', 'My heart!', 'That took me by surprise!', 'Goodness!',
        'Oh, my!', 'What a rush!', 'I felt that everywhere!', 'Gods, what was that?',
        'I nearly lost my breath!', 'Oh, stars!', 'I can hardly think!',
        'That caught me off guard!', 'Sweet mercy!', 'Oh, what a jolt!',
        'I can still feel it!', 'By the Nine!', 'My head is spinning!',
        'That was sudden!', 'Oh, my heart is racing!',
    ];
    $recent = $prepared['recent'] ?? [];
    $seed = crc32(($prepared['name'] ?? '') . '|' . $prepared['key'][2]);
    $start = $seed + (1 + $seed % (count($choices) - 1)) * $prepared['count'];
    for ($i = 0; $i < count($choices); ++$i) {
        $next = $choices[($start + $i) % count($choices)];
        if (awwwEstrusCryWords($next, $names) && !awwwEstrusRepeated($next, $recent, true)) {
            return $next;
        }
    }
    return awwwEstrusCrySound($prepared);
}

// An outcry may be a single word. Keep the speaker's wording in one short
// utterance, without importing a listener, a stage direction or another line.
function awwwEstrusCryWords(string $line, array $names): bool
{
    if (strlen($line) > 180 ||
        preg_match("/\A[¡¿]?\p{L}(?:[\p{L}\p{M} '’…,–—-]|\.\.\.)*[.!?…]*\z/u", $line) !== 1 ||
        preg_match_all("/\p{L}[\p{L}\p{M}]*(?:['’][\p{L}\p{M}]+)*/u", $line) > 8 ||
        preg_match('/\b(?:you|your|yours|yourself|yourselves|thee|thou|thy|dragonborn|dovahkiin|dova|help me|save me|cry of ecstasy)\b/iu', $line) ||
        awwwEstrusVocalization($line)) {
        return false;
    }
    foreach ($names as $name) {
        if (is_string($name) && $name !== '' &&
            preg_match('/(?<!\p{L})' . preg_quote($name, '/') . '(?!\p{L})/iu', $line)) {
            return false;
        }
    }
    return true;
}

// For unusable speech, keep only a safe vocal sound as a fallback.
function awwwEstrusVocalization(string $text): bool
{
    $beat = '(?:a{1,3}h{1,3}|ha{1,3}h?|h{1,2}n{1,3}h?|n{1,3}g?h{1,2}|o{1,3}h{1,3}|u{1,3}gh|uhh|ga{1,3}h|huh|mm+h?)';
    return preg_match('/\A' . $beat . '(?:[ ,.!…—-]+' . $beat . ')?[.!…]*\z/iDu', trim($text)) === 1;
}

function awwwEstrusCrySound(array $prepared, string $input = ''): string
{
    // The actor sets the timbre and pace. The encounter and verified count
    // vary the second breath even if the model keeps offering the same one.
    $voice = crc32(($prepared['name'] ?? '') . '|' . ($prepared['key'][3] ?? $prepared['key'][1]));
    $offset = crc32($prepared['key'][2]) + $prepared['count'] - 1;
    $attacks = ['Ah', 'Hah', 'Ngh', 'Oh', 'Hnn', 'Aah', 'Hnh', 'Ugh'];
    $tails = ['ah', 'hnn', 'ooh', 'hah', 'nnh', 'uhh', 'oh', 'nh', 'aah', 'hnh', 'ngh', 'oohh',
        'mmh', 'haah', 'ugh', 'nngh', 'aahh', 'hhn', 'ohh', 'gaaah'];
    $first = $attacks[($voice + intdiv($offset, 3)) % count($attacks)];
    if (strlen($input) <= 24 && awwwEstrusVocalization($input)) {
        preg_match('/[a-z]{2,7}/i', $input, $match);
        $first = ucfirst(strtolower($match[0]));
    }
    $step = [1, 3, 7, 9, 11, 13, 17, 19][($voice >> 4) % 8];
    $second = $tails[($voice + $offset * $step) % count($tails)];
    return $first . ', ' . $second . '!';
}
