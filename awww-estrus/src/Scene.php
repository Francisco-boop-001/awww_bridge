<?php
declare(strict_types=1);

namespace Awww\Estrus;

final class Scene
{
    private const LONG_SETS = ['tentacle01', 'tentacle02', 'machine01', 'etc02'];
    private const SHORT_SETS = ['machine02', 'etc01', 'etc07', 'etc08', 'etc09'];

    public static function parse(mixed $scene): ?array
    {
        if (!is_string($scene) || strlen($scene) > 48 ||
            preg_match('/\Aestrus_(tentacle0[12]|machine0[12]|etc0[12789])_([se])([1-9])([1-6]?)\z/', strtolower($scene), $match) !== 1) {
            return null;
        }

        [, $set, $kind, $number, $variation] = $match;
        $long = in_array($set, self::LONG_SETS, true);
        $loopEnd = $long ? 8 : 6;
        $stageNumber = (int) $number;

        if ($kind === 'e') {
            if (in_array($set, ['etc07', 'etc08', 'etc09'], true) ||
                !in_array($stageNumber, [1, 4, 6, $loopEnd], true) ||
                !in_array($variation, ['', '1'], true)) {
                return null;
            }
        } elseif (($stageNumber > $loopEnd && $stageNumber !== 9) ||
            ($variation !== '' && !in_array($stageNumber, [4, 6, $loopEnd], true))) {
            return null;
        }

        $stage = $kind . $number . $variation;
        $phase = self::baseStage($stage);
        return [
            'scene' => strtolower($scene),
            'set' => $set,
            'stage' => $stage,
            'phase' => $phase,
            'escape' => str_starts_with($stage, 'e'),
            'escaped' => self::isEscaped($stage),
            'climax' => self::isClimax($set, $stage),
        ];
    }

    public static function isActive(string $stage): bool
    {
        return $stage !== 's9' && !self::isEscaped($stage);
    }

    public static function isEscaped(string $stage): bool
    {
        return in_array($stage, ['e11', 'e41', 'e61', 'e81'], true);
    }

    public static function isClimax(string $set, string $stage): bool
    {
        $phase = self::baseStage($stage);
        return $phase === (in_array($set, self::LONG_SETS, true) ? 's8' : 's6');
    }

    public static function baseStage(string $stage): string
    {
        return preg_match('/\As[1-8][1-6]\z/', $stage) === 1 ? substr($stage, 0, 2) : $stage;
    }

    public static function source(string $set): ?string
    {
        return match ($set) {
            'tentacle01', 'tentacle02' => 'the plague of tentacle attacks sweeping Skyrim',
            'machine01', 'machine02' => 'a Dwemer pressure plate that triggered a strange mechanical contraption',
            'etc01', 'etc02' => 'a slick, monstrous subterranean creature',
            'etc07' => 'a slick creature that ambushed you on a bedroll',
            'etc08' => 'a slick creature that ambushed you on a bed',
            'etc09' => 'a living, viscous ooze',
            default => null,
        };
    }

    public static function opening(string $set, bool $active): ?string
    {
        return match ($set) {
            'tentacle01', 'tentacle02' => 'A plague of tentacle attacks has been sweeping Skyrim. Dark conjured tentacles erupted around you and caught you.',
            'machine01', 'machine02' => 'You stepped on a Dwemer pressure plate. It triggered a strange mechanical contraption that snapped into place and locked you in its restraints.',
            'etc01', 'etc02' => 'A slick, monstrous subterranean creature lunged out and pinned you down.',
            'etc07' => 'A slick creature ambushed you on a bedroll and pinned you down.',
            'etc08' => 'A slick creature ambushed you on a bed and pinned you down.',
            'etc09' => 'A living, viscous ooze surged over you and held you fast.',
            default => null,
        };
    }

    public static function pose(string $set, string $stage, bool $active = true): ?string
    {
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

        if ($clause === null) {
            return null;
        }
        $lead = $active ? 'You are ' : 'You were ';
        $possessive = $active ? 'your' : 'your';
        return $lead . str_replace('{p}', $possessive, $clause);
    }

    public static function phaseText(string $set, string $stage, bool $active): ?string
    {
        if (self::parse('estrus_' . $set . '_' . $stage) === null) {
            return null;
        }

        $base = self::baseStage($stage);
        $climax = in_array($set, self::LONG_SETS, true) ? 's8' : 's6';
        return match ($base) {
            's1' => $active ? 'It just caught you before you could get away.' : 'It caught you before you could get away.',
            's2' => $active ? 'You are bound tightly and immobilized.' : 'You were bound tightly and immobilized.',
            's3' => 'It stripped your clothes off, leaving you naked and exposed.',
            's9' => 'It finally let up, leaving you collapsed, flushed, and exhausted afterward.',
            $climax => $active
                ? 'The forced penetration has turned frantic and overwhelming, driving you toward climax.'
                : 'The forced penetration turned frantic and overwhelming, driving you toward climax.',
            's4', 's6' => $active
                ? 'While bound and naked, it is forcing relentless vaginal penetration on you.'
                : 'While bound and naked, it forced relentless vaginal penetration on you.',
            's5', 's7' => $active
                ? 'It is forcing its way deeper and more aggressively.'
                : 'It forced its way deeper and more aggressively.',
            'e1', 'e4', 'e6', 'e8' => $active
                ? 'You are struggling desperately to tear free.'
                : 'You struggled desperately to tear free.',
            'e11', 'e41', 'e61', 'e81' => 'You managed to tear free from its grip.',
            default => null,
        };
    }
}


