<?php
declare(strict_types=1);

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

// Only fingerprints of words from the last three accepted lines in this encounter.
// Never paste generated dialogue back into the cue or the completed memory.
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

function awwwEstrusRepeated(#[SensitiveParameter] string $text, array $recent): bool
{
    $words = awwwEstrusReactionSignature($text);
    if (!$words) {
        return true;
    }
    $content = static function (array $tokens): array {
        $common = awwwEstrusReactionSignature('the a an it is was are this that my I am and to of in on me for no not again');
        return array_unique(array_diff($tokens, $common));
    };
    $current = $content($words);
    foreach ($recent as $past) {
        if ($past === $words) {
            return true;
        }
        $other = $content($past);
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

// CHIM may supply a new listener or rechat target after text transformation.
// Authorize one complete native frame, including any alternate speech text.
function awwwEstrusSpeechWire(string $name, Closure $accept): Closure
{
    return static function (string $chunk, int $flags = 0) use ($name, $accept): string {
        static $sent = false, $partial = '', $discard = false;
        $result = '';
        $prefix = $name . '|ScriptQueue|';
        foreach (preg_split('/(?<=\n)/', $chunk, -1, PREG_SPLIT_NO_EMPTY) as $part) {
            $complete = str_ends_with($part, "\n");
            if ($discard || strlen($partial) + strlen($part) > 4096) {
                $partial = '';
                $discard = !$complete;
                continue;
            }
            $partial .= $part;
            if (!$complete) {
                continue;
            }
            $line = $partial;
            $partial = '';
            if (trim($line) === '' || trim($line) === 'X-CUSTOM-CLOSE') {
                $result .= $line;
                continue;
            }
            if ($sent || !str_starts_with($line, $prefix)) {
                continue;
            }
            $sent = true;
            $fields = explode('/', rtrim(substr($line, strlen($prefix)), "\r\n"));
            if (count($fields) !== 8 || !$accept($fields[0], $fields[4])) {
                continue;
            }
            $fields[2] = '';
            $fields[6] = 'explicit_disable_rechat';
            $result .= $prefix . implode('/', $fields) . "\r\n";
        }
        return $result;
    };
}

function awwwEstrusCryWire(string $name, ?string $sound = null): Closure
{
    return awwwEstrusSpeechWire($name, static function (string $text, string $phonetic) use ($sound): bool {
        $expected = $sound ?? ($GLOBALS['awww_estrus_cry_sound'] ?? null);
        return $text === $expected && ($phonetic === '' || $phonetic === $expected);
    });
}
