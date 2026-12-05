<?php
declare(strict_types=1);

function awwwParseRequestText(string $text): ?array
{
    if (strlen($text) > 4096) {
        return null;
    }

    $countKeys = [
        'gentle', 'rough', 'kisses', 'french', 'pecks', 'pokes',
        'pinches', 'boops', 'flicks', 'chin', 'lap', 'asleep',
    ];
    $pattern = <<<'REGEX'
~\{"v":1,"formid":(?<formid>-?[0-9]{1,10}),"seconds":(?<seconds>[0-9]{1,4}),"name":"(?<name>[^"\\|\x00-\x1f]{1,80})","raw":"v=1;end=(?<end>left|enough|fight|cut);mood=(?<mood>[^;="\\|\x00-\x1f]{0,120});rel=[^;="\\|\x00-\x1f]{0,120}
REGEX;
    foreach ($countKeys as $key) {
        $pattern .= ";{$key}=(?<{$key}>[0-9]{1,4})";
    }

    if (preg_match($pattern . '"\}$~D', $text, $match, PREG_OFFSET_CAPTURE) !== 1 ||
        !mb_check_encoding($match[0][0], 'UTF-8')) {
        return null;
    }

    $prefix = substr($text, 0, $match[0][1]);
    if ($prefix !== '' && !str_starts_with($prefix, '(Context location:')) {
        return null;
    }

    $formid = (int) $match['formid'][0];
    $seconds = (int) $match['seconds'][0];
    if ($formid < -2147483648 || $formid > 2147483647 || $seconds > 3600) {
        return null;
    }

    $counts = [];
    foreach ($countKeys as $key) {
        $counts[$key] = (int) $match[$key][0];
    }
    return [
        'path' => $prefix === '' ? 'log' : 'request',
        'formid' => $formid,
        'seconds' => $seconds,
        'name' => $match['name'][0],
        'end' => $match['end'][0],
        'mood' => $match['mood'][0],
        'counts' => $counts,
    ];
}

function awwwStableRefId(?string $refid): ?string
{
    if ($refid === null || preg_match('/\A(?:0x)?([a-f0-9]{8})\z/i', $refid, $match) !== 1) {
        return null;
    }

    $hex = strtoupper($match[1]);
    return $hex === '00000000' || str_starts_with($hex, 'FF') ? null : $hex;
}

function awwwFormIdMatches(int $formid, ?string $coreRefid): bool
{
    return sprintf('%08X', $formid & 0xffffffff) === awwwStableRefId($coreRefid);
}
