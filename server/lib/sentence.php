<?php
declare(strict_types=1);

function awwwMoodKey(string $mood): string
{
    $key = strtolower($mood);
    return awwwMoodForm($key) === '' ? '' : $key;
}

function awwwMoodForm(string $key): string
{
    return match ($key) {
        'startled', 'puzzled', 'relieved', 'wary', 'annoyed', 'furious', 'surprised',
        'amused', 'curious', 'shy', 'relaxed', 'warm', 'content', 'happy', 'dreamy',
        'blissful', 'bashful', 'flustered', 'adoring', 'soft', 'cozy' => 'seemed',
        'glaring', 'huffing', 'fuming', 'pouting', 'giggling', 'smiling', 'teasing',
        'smirking', 'melting', 'warming up' => 'was',
        default => '',
    };
}

function awwwBuildSentence(array $parsed, string $npc, string $player, bool $mentionKisses): array
{
    $nothing = ['kind' => 'nothing', 'text' => '', 'hasAction' => false];
    $counts = $parsed['counts'];
    $end = $parsed['end'];
    if ($end === 'cut' || $counts['asleep'] !== 0) {
        return $nothing;
    }

    $hasPat = $counts['gentle'] + $counts['rough'] > 0;
    $actionText = [
        'boops' => "booped {$npc}'s nose",
        'pokes' => "poked {$npc}'s cheek",
        'pinches' => "pinched {$npc}'s cheek",
        'flicks' => "flicked {$npc}'s forehead",
    ];
    if ($mentionKisses) {
        $actionText['chin'] = "held {$npc}'s chin";
        $actionText['kisses'] = "kissed $npc";
        $counts['kisses'] += $counts['pecks'] + $counts['french'];
    }
    $actions = [];
    foreach ($actionText as $key => $clause) {
        if ($counts[$key] > 0) {
            $actions[] = $clause;
        }
    }
    $actions = array_slice($actions, 0, 3);

    $kind = 'full';
    if ($hasPat) {
        $manner = $counts['gentle'] >= $counts['rough'] ? 'gently' : 'roughly';
        $first = "$manner patted {$npc}'s head";
    } elseif ($actions !== []) {
        $first = array_shift($actions);
    } elseif ($end === 'left') {
        return $nothing;
    } else {
        $first = "kept touching $npc";
        $kind = 'neutral';
    }

    if ($counts['lap'] > 0) {
        $first .= " while $npc lay with {$npc}'s head in {$player}'s lap";
    } elseif ($hasPat) {
        $first .= match (true) {
            $parsed['seconds'] < 5 => ' for a moment',
            $parsed['seconds'] <= 30 => ' for a while',
            default => ' for a long while',
        };
    }

    $mood = awwwMoodKey($parsed['mood']);
    $ending = match ($end) {
        'fight' => " $npc had enough and looked ready to settle it with fists.",
        'enough' => " $npc had enough and pulled away.",
        default => $mood === '' ? '' : " $npc " . awwwMoodForm($mood) . " $mood.",
    };

    while (true) {
        $clauses = ["$player $first", ...$actions];
        $last = array_pop($clauses);
        $text = ($clauses === [] ? $last : implode(', ', $clauses) . " and $last") . '.' . $ending;
        if (mb_strlen($text, 'UTF-8') <= 300) {
            return ['kind' => $kind, 'text' => $text, 'hasAction' => $kind === 'full' && (!$hasPat || $actions !== [])];
        }
        if ($actions !== []) {
            array_pop($actions);
        } elseif ($end === 'left' && $ending !== '') {
            $ending = '';
        } else {
            return $nothing;
        }
    }
}

function awwwPromptLine(array $memory, string $player, bool $recentEnough): string
{
    if ($memory['scenes'] < 1 || !$recentEnough) {
        return '';
    }

    $frequency = match ($memory['scenes']) {
        1 => 'once',
        2 => 'twice',
        default => 'several times',
    };
    $line = "$player has fussed over you playfully (head pats and the like) $frequency";
    if (mb_strlen($line, 'UTF-8') > 200) {
        return '';
    }
    $tail = match ($memory['last_end']) {
        'enough', 'fight' => '; last time you had enough of it',
        'left' => match (awwwMoodForm($memory['last_mood'])) {
            'seemed' => '; last time you seemed ' . $memory['last_mood'],
            'was' => '; last time you were ' . $memory['last_mood'],
            default => '',
        },
        default => '',
    };
    return mb_strlen($line . $tail, 'UTF-8') <= 200 ? $line . $tail : $line;
}
