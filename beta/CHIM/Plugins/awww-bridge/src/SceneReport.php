<?php
declare(strict_types=1);

namespace AwwwBridge;

final class SceneReport
{
    private const COUNT_KEYS = [
        'gentle', 'rough', 'kisses', 'french', 'pecks', 'pokes',
        'pinches', 'boops', 'flicks', 'chin', 'lap', 'asleep',
    ];

    private const MOODS = [
        'startled', 'puzzled', 'relieved', 'wary', 'annoyed', 'furious', 'surprised', 'amused', 'curious',
        'shy', 'relaxed', 'warm', 'content', 'happy', 'dreamy', 'blissful', 'bashful', 'flustered', 'adoring',
        'soft', 'cozy', 'glaring', 'huffing', 'fuming', 'pouting', 'giggling', 'smiling', 'teasing', 'smirking',
        'melting', 'warming up',
    ];

    /**
     * Parses only the exact raw Awww v1 report. Unused relationship text is validated, then discarded.
     *
     * @return array{end: string, mood: string, counts: array<string, int>}|null
     */
    public static function parse(string $report): ?array
    {
        if ($report === '' || strlen($report) > 4096 || !mb_check_encoding($report, 'UTF-8')) {
            return null;
        }

        $pattern = '~\Av=1;end=(?<end>left|enough|fight|cut);mood=(?<mood>[^;="\\\\|\x00-\x1f]{0,120});rel=[^;="\\\\|\x00-\x1f]{0,120}';
        foreach (self::COUNT_KEYS as $key) {
            $pattern .= ';' . $key . '=(?<count_' . $key . '>[0-9]{1,4})';
        }
        if (preg_match($pattern . '\z~D', $report, $match) !== 1) {
            return null;
        }

        $counts = [];
        foreach (self::COUNT_KEYS as $key) {
            $counts[$key] = (int) $match['count_' . $key];
        }

        $mood = strtolower($match['mood']);
        if (!in_array($mood, self::MOODS, true)) {
            $mood = '';
        }

        return ['end' => $match['end'], 'mood' => $mood, 'counts' => $counts];
    }

    /**
     * Removes kiss, peck and chin-touch counts when the user has disabled that wording.
     *
     * @param array{end: string, mood: string, counts: array<string, int>} $scene
     * @return array{end: string, mood: string, counts: array<string, int>}
     */
    public static function forStorage(array $scene, bool $mentionKisses): array
    {
        if (!$mentionKisses) {
            foreach (['kisses', 'french', 'pecks', 'chin'] as $key) {
                $scene['counts'][$key] = 0;
            }
        }

        return $scene;
    }

    /**
     * Encodes exactly the twelve normalized counts, in their fixed v1 order.
     *
     * @param array<string, int> $counts
     */
    public static function encodeCounts(array $counts): string
    {
        $encoded = [];
        foreach (self::COUNT_KEYS as $key) {
            $value = $counts[$key] ?? null;
            if (!is_int($value) || $value < 0 || $value > 9999) {
                return '';
            }
            $encoded[] = (string) $value;
        }

        return implode(',', $encoded);
    }

    /**
     * Decodes only a complete fixed count vector; arbitrary report text is never accepted.
     *
     * @return array<string, int>|null
     */
    public static function decodeCounts(string $encoded): ?array
    {
        if (preg_match('/\A[0-9]{1,4}(?:,[0-9]{1,4}){11}\z/', $encoded) !== 1) {
            return null;
        }
        $values = array_map('intval', explode(',', $encoded));

        return array_combine(self::COUNT_KEYS, $values) ?: null;
    }

    /**
     * Returns a short, deterministic line made from normalized facts, or null for a scene with no journal value.
     *
     * @param array{end: string, mood: string, counts: array<string, int>} $scene
     */
    public static function summary(array $scene, int $seconds): ?string
    {
        if ($seconds < 0 || $seconds > 3600 || !isset($scene['counts']) || !is_array($scene['counts'])
            || !in_array($scene['end'] ?? null, ['left', 'enough', 'fight', 'cut'], true)
            || self::encodeCounts($scene['counts']) === '' || $scene['end'] === 'cut'
            || ($scene['counts']['asleep'] ?? 0) > 0) {
            return null;
        }

        $counts = $scene['counts'];
        $actions = [];
        $gentle = (int) $counts['gentle'];
        $rough = (int) $counts['rough'];
        if ($gentle > 0 && $rough > 0) {
            $actions[] = $gentle . ' gentle and ' . $rough . ' rough head pats';
        } elseif ($gentle > 0) {
            $actions[] = self::countLabel($gentle, 'gentle head pat', 'gentle head pats');
        } elseif ($rough > 0) {
            $actions[] = self::countLabel($rough, 'rough head pat', 'rough head pats');
        }

        foreach ([
            'boops' => ['nose boop', 'nose boops'],
            'pokes' => ['cheek poke', 'cheek pokes'],
            'pinches' => ['cheek pinch', 'cheek pinches'],
            'flicks' => ['forehead flick', 'forehead flicks'],
            'chin' => ['chin touch', 'chin touches'],
        ] as $key => $label) {
            if (($counts[$key] ?? 0) > 0) {
                $actions[] = self::countLabel((int) $counts[$key], $label[0], $label[1]);
            }
        }
        $kisses = (int) ($counts['kisses'] ?? 0) + (int) ($counts['french'] ?? 0) + (int) ($counts['pecks'] ?? 0);
        if ($kisses > 0) {
            $actions[] = self::countLabel($kisses, 'kiss', 'kisses');
        }
        if (($counts['lap'] ?? 0) > 0) {
            $actions[] = 'lap time';
        }
        $actions = array_slice($actions, 0, 3);

        if ($actions === []) {
            if ($scene['end'] === 'left') {
                return null;
            }
            $base = 'The scene ended';
        } else {
            $base = 'The player gave you ' . implode(', ', $actions);
        }

        $line = $actions === [] ? $base : $base . '.';
        $ending = match ($scene['end']) {
            'enough' => $actions === [] ? ' when you pulled away.' : ' You pulled away.',
            'fight' => $actions === [] ? ' when you became ready to fight.' : ' You became ready to fight.',
            default => '',
        };
        $line .= $ending;
        $moodKey = is_string($scene['mood'] ?? null) ? strtolower($scene['mood']) : '';
        if (!in_array($moodKey, self::MOODS, true)) {
            $moodKey = '';
        }
        if ($moodKey !== '') {
            $line .= ' You seemed ' . $moodKey . '.';
        }

        return mb_strlen($line, 'UTF-8') <= 200 ? $line : null;
    }

    private static function countLabel(int $count, string $singular, string $plural): string
    {
        return $count . ' ' . ($count === 1 ? $singular : $plural);
    }

    /**
     * Returns a bounded line for the NPC's own player turn.
     *
     * @param list<string> $summaries Most recent summary first.
     */
    public static function reminder(array $summaries): ?string
    {
        $summaries = array_values(array_filter($summaries, static fn (mixed $line): bool => is_string($line) && $line !== ''));
        if ($summaries === []) {
            return null;
        }
        $frequency = match (count($summaries)) {
            1 => 'once',
            2 => 'twice',
            default => 'several times',
        };
        $line = 'The player has fussed over you playfully ' . $frequency . '. Last time: ' . $summaries[0];

        return mb_strlen($line, 'UTF-8') <= 200 ? $line : null;
    }
}
