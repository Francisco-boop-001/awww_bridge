<?php
declare(strict_types=1);

namespace Awww\Estrus;

final class Voice
{
    public static function instruction(string $kind, bool $hold, ?array $lastStyle): array
    {
        if ($kind === 'cry') {
            $instruction = 'Let one unexpected cry escape in your own words. Keep it in character, from restrained to startled. Speak into the air with no addressee. React only to the moment just felt. Omit names, second person, counts, requests, replies, narration and assumptions about anyone nearby. Vary the opening and rhythm.';
            $maxWords = 12;
        } else {
            $instruction = 'Speak a short thought in your own words about one detail you feel right now. Let your personality shape it. Speak into the air with no addressee. Find a fresh opening and image. Omit names, second person, requests, replies, narration and assumptions about anyone nearby. Leave out technical terms.';
            if ($hold) {
                $instruction .= ' The struggle has lasted a while. Let strain or fatigue show without inventing another event.';
            }
            $maxWords = 18;
        }

        if (isset($lastStyle['cadence'], $lastStyle['sentences']) &&
            in_array($lastStyle['cadence'], ['brief', 'short', 'steady'], true) &&
            is_int($lastStyle['sentences']) && $lastStyle['sentences'] >= 1 && $lastStyle['sentences'] <= 3) {
            $instruction .= ' The last confirmed line had a ' . $lastStyle['cadence'] . ' cadence across ' .
                ($lastStyle['sentences'] === 1 ? 'one sentence' : $lastStyle['sentences'] . ' sentences') .
                '. Try a different rhythm without echoing the wording.';
        }

        return ['instruction' => $instruction, 'max_words' => $maxWords];
    }

    /** Remember a purpose only after the game reports delivery. No words are retained. */
    public static function purpose(array $state, array $ticket): string
    {
        if ($ticket['kind'] === 'cry') {
            return 'cry';
        }
        if (str_starts_with($ticket['phase'],'e')) {
            return 'attempt';
        }
        if ($ticket['hold']) {
            return 'assess';
        }
        return !isset($state['delivered_stage']) ? 'notice'
            : ($state['delivered_stage']['purpose'] === 'adapt' ? 'contrast' : 'adapt');
    }

    public static function direction(string $purpose, string $set): string
    {
        return match ($purpose) {
            'notice' => str_starts_with($set, 'machine')
                ? ' Notice one concrete detail of the mechanism. Its workings and exact trigger remain unknown.'
                : ' Find one concrete detail of the immediate restraint. Leave its cause unknown.',
            'attempt' => ' Focus on the effort to get free. Assume neither success nor a countdown.',
            'adapt' => ' Let one change in pressure or balance shape how you respond. Avoid repeating the initial surprise.',
            'contrast' => ' Choose a new detail of the present predicament. Give it the outlook of your character.',
            'assess' => ' Pause to assess what is still happening. Do not repeat the first alarm or claim an escape.',
            default => '',
        };
    }

    public static function situation(array $state, bool $active, ?int $eventCount = null, bool $hold = false): string
    {
        $set = is_string($state['set'] ?? null) ? $state['set'] : '';
        $stage = is_string($state['stage'] ?? null) ? $state['stage'] : '';
        $opening = Scene::opening($set, $active);
        $phase = Scene::phaseText($set, $stage, $active);
        $pose = Scene::pose($set, $stage, $active);
        $parts = [];

        if ($opening !== null) {
            $parts[] = $opening;
        }
        $escaped = !$active && ($state['mode'] ?? null) === 2;
        // A final pose can lag the release event. Keep the last verified observation in the past.
        if (!$active && !$escaped && Scene::isEscaped($stage)) {
            $phase = 'You tried to get free.';
            $pose = null;
        } elseif ($escaped && $stage === 's9') {
            $phase = $pose = null;
        } elseif ($escaped && !Scene::isEscaped($stage)) {
            $parts[] = 'Before you escaped, this is what happened.';
        }
        if ($phase !== null) {
            $parts[] = $phase;
        }
        if ($pose !== null) {
            $parts[] = $pose;
        }

        if ($eventCount !== null) {
            if ($eventCount < 1) {
                return '';
            }
            $parts[] = 'You just experienced your ' . self::ordinal($eventCount) . ' climax of this encounter.';
        } else {
            $count = is_int($state['count'] ?? null) ? max(0, $state['count']) : 0;
            if ($count === 0) {
                $parts[] = 'No climax has been confirmed.';
            } elseif ($count === 1) {
                $parts[] = 'One climax has been confirmed.';
            } else {
                $parts[] = $count . ' climaxes have been confirmed.';
            }
        }

        if ($hold) {
            $parts[] = 'The struggle is still going on.';
        }

        if (!$active) {
            $parts[] = $escaped && !Scene::isEscaped($stage)
                ? 'You broke free. The encounter is over.' : 'The encounter has ended.';
        }
        return implode(' ', $parts);
    }

    public static function styleFingerprint(string $text): ?array
    {
        if ($text === '' || strlen($text) > 4096 || str_contains($text, "\0") ||
            preg_match('//u', $text) !== 1) {
            return null;
        }

        $trimmed = trim($text);
        if ($trimmed === '') {
            return null;
        }
        $matched = preg_match_all('/[\p{L}\p{N}]+/u', $trimmed, $words);
        if (!is_int($matched) || $matched < 1) {
            return null;
        }

        $cadence = match (true) {
            $matched <= 6 => 'brief',
            $matched <= 12 => 'short',
            default => 'steady',
        };
        $sentenceMarks = preg_match_all('/[.!?]+/u', $trimmed, $marks);
        $sentences = min(3, max(1, is_int($sentenceMarks) ? $sentenceMarks : 1));
        $ending = match (true) {
            preg_match('/\?\s*\z/u', $trimmed) === 1 => 'question',
            preg_match('/!\s*\z/u', $trimmed) === 1 => 'emphatic',
            default => 'plain',
        };

        return ['cadence' => $cadence, 'sentences' => $sentences, 'ending' => $ending];
    }

    private static function ordinal(int $number): string
    {
        return match ($number) {
            1 => 'first',
            2 => 'second',
            3 => 'third',
            4 => 'fourth',
            5 => 'fifth',
            6 => 'sixth',
            7 => 'seventh',
            8 => 'eighth',
            9 => 'ninth',
            10 => 'tenth',
            default => $number . match ($number % 100) {
                11, 12, 13 => 'th',
                default => match ($number % 10) { 1 => 'st', 2 => 'nd', 3 => 'rd', default => 'th' },
            },
        };
    }
}
