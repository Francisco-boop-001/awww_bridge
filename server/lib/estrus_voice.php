<?php
declare(strict_types=1);

// These are acting directions, never scripted dialogue. Keep the physical facts in awwwEstrusPhase.
function awwwEstrusReactionDirection(string $stage, bool $hold): string
{
    $phase = awwwEstrusBaseStage($stage);
    if ($hold && $phase === 's4') {
        return 'The relentless thrusting will not stop—let physical strain, breathlessness, or slipping control show.';
    }
    if ($hold && $phase === 's6') {
        return 'Enduring wave after wave is breaking your focus—let ragged breath, helplessness, or raw desperation slip out.';
    }
    return match ($phase) {
        's1' => 'React to the sudden ambush as it grabs you—shock, panic, or a sharp curse.',
        's2' => 'React to being pinned helplessly and unable to tear your limbs free.',
        's3' => 'React to your clothes being torn away—raw humiliation, dread, or fury at being left bare.',
        's4' => 'React to the brutal, relentless penetration—strain, disbelief, raw defiance, or a ragged gasp.',
        's5' => 'React with sharp alarm and physical shock as it drives deeper and harder.',
        's6' => 'Your strength is giving out under the relentless assault—let raw exhaustion, dread, or broken grit show.',
        's7' => 'The sensation is overwhelming your senses—show how close you are to losing coherence.',
        's9' => 'It finally let go—let the trembling, flushed, spent aftermath spill out in a quiet, shaky thought.',
        'e1', 'e4', 'e6', 'e8' => 'A frantic opening to rip free—let desperate urgency and physical effort drive the words.',
        'e11', 'e41', 'e61', 'e81' => 'Torn loose at last—let ragged relief, shock, or shaken disbelief break out.',
        default => '',
    };
}

function awwwEstrusReactionCue(array $offer): string
{
    $source = awwwEstrusSource($offer['set']);
    $phase = awwwEstrusPhase($offer['set'], $offer['stage'], true, true);
    $count = max(0, (int) ($offer['count'] ?? 0));
    $climax = match (true) {
        $count === 1 => 'It has already forced you to climax once. ',
        $count > 1 => "It has already forced you to climax {$count} times. ",
        default => '',
    };
    $timing = !empty($offer['hold']) ? 'This relentless assault has dragged on without letting up. ' : '';
    $direction = awwwEstrusReactionDirection($offer['stage'], !empty($offer['hold']));
    if (!empty($offer['deferred'])) {
        $direction .= ' Catch a ragged breath and react aloud to what is still happening to your body right now.';
    }
    return "You are caught by {$source}. {$phase} {$climax}{$timing}{$direction} " .
        "React aloud in your own voice and personality — raw, visceral, and unfiltered, never polite or mild. " .
        "Find fresh words and rhythm. Avoid repeating earlier openings, imagery, prayers, or refrains. " .
        "Override normal reply length: give one brief, breathless reaction, up to two short sentences and 18 words total. " .
        "It has no addressee. No names, second person, requests, replies, narration, or actions. " .
        "Do not assume anyone caused this or is present. Do not act out a climax peak itself — leave that for climax cries. " .
        "Speak a short thought in words; a gasp alone is not enough.";
}

// Fingerprint words without storing generated dialogue in the encounter.
// Keep contractions and possessives whole so apostrophes do not inflate token overlap.
function awwwEstrusReactionSignature(#[SensitiveParameter] string $text): array
{
    $normalized = mb_strtolower(str_replace('’', "'", $text), 'UTF-8');
    preg_match_all("/\p{L}[\p{L}\p{M}]*(?:['][\p{L}\p{M}]+)*|\p{N}+/u", $normalized, $matches);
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
    $common = awwwEstrusReactionSignature("the a an it is was are this that my I am i'm it's and to of in on by me for no not again" .
        ($cry ? ' ah ahh aah aaah aahh hah haah oh ohh ooh oohh uh uhh ugh ngh nngh hnn hhn nnh hnh huh mmh gah gaah gaaah' : ''));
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
        if ($shared >= 2 && ($cry
            ? 2 * $shared > max(count($current), count($other))
            : 2 * $shared >= max(count($current), count($other)))) {
            return true;
        }
        // Also catch a borrowed run of four words when at least three are non-filler content words.
        $previous = implode(' ', $past);
        for ($i = 3; $i < count($words); ++$i) {
            $window = array_slice($words, $i - 3, 4);
            if (count(array_diff($window, $common)) >= 3 && str_contains($previous, implode(' ', $window))) {
                return true;
            }
        }
    }
    return false;
}

function awwwEstrusCryDirection(array $prepared): string
{
    $directions = [
        'Let overwhelming sensation snap your breath mid-word.',
        'Try to bite it back and fail as the peak breaks through.',
        'Let a ragged, breathless groan spill into a broken curse or fragment.',
        'Lose your train of thought completely as the climax hits.',
        'Give a sharp, shuddering involuntary cry you cannot hold back.',
        'Let exhaustion and helpless pleasure strip away your composure.',
    ];
    $offset = crc32($prepared['key'][2]) + $prepared['count'];
    return $directions[$offset % count($directions)];
}

// Accept a brief organic exclamation or vocalization from the character model.
// If the model echoes itself or outputs unsafe prose, fall back to a varied
// vocalization instead of canned English words.
function awwwEstrusCryLine(array $prepared, #[SensitiveParameter] string $line, array $names): string
{
    $validWords = awwwEstrusCryWords($line, $names);
    $validVocal = !$validWords && strlen($line) <= 48 && awwwEstrusVocalization($line);
    if (!$validWords && !$validVocal) {
        return awwwEstrusCrySound($prepared, $line);
    }
    $recent = $prepared['recent'] ?? [];
    if (!awwwEstrusRepeated($line, $recent, true)) {
        return $line;
    }
    return awwwEstrusCrySound($prepared);
}

// An outcry may be a single word or a short burst with one internal exclamation.
// Keep the speaker's wording in one short utterance, without importing a listener,
// a stage direction, multi-sentence prose or another line.
function awwwEstrusCryWords(string $line, array $names): bool
{
    if (strlen($line) > 180 ||
        preg_match("/\A[¡¿]?\p{L}(?:[\p{L}\p{M} '’…,–—-]|\.\.\.|[!?]+(?=\s+\p{L}))*[.!?…—-]*\z/u", $line) !== 1 ||
        preg_match_all('/[!?]+\s+\p{L}/u', $line) > 1 ||
        preg_match('/[!?]+\s+\p{L}.*\.\z/u', $line) !== 0 ||
        awwwEstrusVocalization($line)) {
        return false;
    }
    $words = preg_match_all("/\p{L}[\p{L}\p{M}]*(?:['’][\p{L}\p{M}]+)*/u", $line);
    if ($words < 1 || $words > 14 ||
        preg_match('/\b(?:you|your|yours|yourself|yourselves|thee|thou|thy|dragonborn|dovahkiin|dova|help me|save me|cry of ecstasy|climax cry)\b/iu', $line)) {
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

// For unusable or repeated speech, keep only a safe vocal sound as a fallback.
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
    $recent = $prepared['recent'] ?? [];
    $fallback = null;
    for ($try = 0; $try < count($tails); ++$try) {
        $second = $tails[($voice + $offset * $step + $try) % count($tails)];
        if (strtolower($second) === strtolower($first)) {
            continue;
        }
        $candidate = $first . '—' . $second . '!';
        $fallback ??= $candidate;
        if (!awwwEstrusRepeated($candidate, $recent, true)) {
            return $candidate;
        }
    }
    return $fallback ?? ($first . '—nngh!');
}

// CHIM may supply a new listener or rechat target after text transformation.
// Authorize one complete native frame, including any alternate speech text.
function awwwEstrusSpeechWire(string $name, Closure $accept): Closure
{
    $historyDisabled = isset($GLOBALS['PATCH_DONT_STORE_SPEECH_ON_DB']);
    return static function (string $chunk, int $flags = 0) use ($name, $accept, $historyDisabled): string {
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
            // CHIM logs prechat/chat immediately after echo, even if this
            // filter returns nothing. Only an accepted frame may be logged.
            if (!$historyDisabled) {
                $GLOBALS['PATCH_DONT_STORE_SPEECH_ON_DB'] = true;
            }
            if ($sent || !str_starts_with($line, $prefix)) {
                continue;
            }
            $sent = true;
            $fields = explode('/', rtrim(substr($line, strlen($prefix)), "\r\n"));
            if (count($fields) !== 8 || !$accept($fields[0], $fields[4])) {
                continue;
            }
            if (!$historyDisabled) {
                unset($GLOBALS['PATCH_DONT_STORE_SPEECH_ON_DB']);
            }
            $GLOBALS['SCRIPTLINE_LISTENER_ATOMIC'] = '';
            $GLOBALS['SCRIPTLINE_RECHAT_TARGET'] = '';
            $fields[2] = '';
            $fields[3] = '';
            $fields[6] = 'explicit_disable_rechat';
            $result .= $prefix . implode('/', $fields) . "\r\n";
        }
        return $result;
    };
}

function awwwEstrusCryWire(string $name, ?string $sound = null, ?array $prepared = null): Closure
{
    return awwwEstrusSpeechWire($name, static function (string $text, string $phonetic) use ($sound, $prepared): bool {
        $expected = $sound ?? ($GLOBALS['awww_estrus_cry_sound'] ?? null);
        return $text === $expected && ($phonetic === '' || $phonetic === $expected) &&
            ($prepared === null || awwwEstrusApproveCry($prepared, $text));
    });
}
