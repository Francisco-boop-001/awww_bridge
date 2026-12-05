<?php
declare(strict_types=1);

$parser = __DIR__ . '/../server/lib/payload.php';
if (is_file($parser)) {
    require_once $parser;
}
$pre = '(Context location: Whiterun)Dragonborn:';
$ok = '{"v":1,"formid":666772,"seconds":12,"name":"Lydia","raw":"v=1;end=left;mood=content;rel=follower;gentle=9;rough=0;kisses=0;french=0;pecks=0;pokes=0;pinches=0;boops=1;flicks=0;chin=0;lap=0;asleep=0"}';
$p = awwwParseRequestText($ok);
check($p !== null && $p['path'] === 'log' && $p['formid'] === 666772 && $p['seconds'] === 12, 'log path parses');
check($p['name'] === 'Lydia' && $p['end'] === 'left' && $p['mood'] === 'content', 'fields');
check($p['counts']['gentle'] === 9 && $p['counts']['boops'] === 1 && $p['counts']['asleep'] === 0, 'counts');
check(awwwParseRequestText($pre . $ok)['path'] === 'request', 'request path');
check(awwwParseRequestText('junk' . $ok) === null, 'unknown prefix rejected');
check(awwwParseRequestText($ok . ' ') === null, 'trailing byte rejected');
check(awwwParseRequestText(str_replace('"v":1', '"v":2', $ok)) === null, 'outer v=2 rejected');
check(awwwParseRequestText(str_replace('v=1;end', 'v=2;end', $ok)) === null, 'inner v=2 rejected');            // Review Focus 1
check(awwwParseRequestText(str_replace('end=left', 'end=nap', $ok)) === null, 'unknown end rejected');
check(awwwParseRequestText(str_replace('"seconds":12', '"seconds":3601', $ok)) === null, 'seconds range');
check(awwwParseRequestText(str_replace('666772', '4294967296', $ok)) === null, 'formid range');
check(awwwParseRequestText(str_replace('Lydia', "J'zargo", $ok))['name'] === "J'zargo", 'apostrophe name');   // Review Focus 2
check(awwwParseRequestText(str_replace('Lydia', 'Brynjólf', $ok))['name'] === 'Brynjólf', 'utf-8 name');
check(awwwParseRequestText(str_replace('Lydia', "Bryn\xF3lf", $ok)) === null, 'invalid utf-8 in match rejected');
check(awwwParseRequestText(str_replace('Lydia', 'Ly|dia', $ok)) === null, 'pipe in name rejected');
check(awwwParseRequestText(str_replace('mood=content', 'mood=' . str_repeat('x', 121), $ok)) === null, 'mood too long');
check(awwwParseRequestText(str_replace('mood=content', 'mood=Довольна', $ok))['mood'] === 'Довольна', 'translated mood passes parser');
$evil = '(Context location: ' . $ok . ')' . $ok . ':';                                                      // Review Focus 3
$q = awwwParseRequestText($evil . str_replace('Lydia', 'Mjoll', $ok));
check($q !== null && $q['name'] === 'Mjoll' && $q['path'] === 'request', 'only the real trailing payload is used');
check(awwwParseRequestText(str_repeat('a', 4097)) === null, 'over 4096 bytes rejected');
check(awwwFormIdMatches(666772, '000A2C94') && awwwFormIdMatches(666772, '0x000a2c94'), 'full ID match with case-insensitive hex');
check(!awwwFormIdMatches(666772, '000A2C95'), 'mismatch');
check(awwwFormIdMatches(-33535739, 'FE004905') && !awwwFormIdMatches(-33535739, 'FE004906'), 'signed light reference ID uses all eight hex digits');
check(!awwwFormIdMatches(666772, '') && !awwwFormIdMatches(666772, null) && !awwwFormIdMatches(666772, 'xyz'), 'unusable stored ID is rejected');
check(!awwwFormIdMatches(666772, '050A2C94'), 'full IDs with different load indexes are different actors');
check(!awwwFormIdMatches(0x02012ABC, 'FE001ABC'), 'a regular and light reference cannot share identity by suffix');
check(!awwwFormIdMatches(-33535739, 'FE005905'), 'same local ID in different light plugins is rejected');
check(!awwwFormIdMatches(0, '00000000') && !awwwFormIdMatches(-16777151, 'FF000041'), 'null and runtime-created IDs cannot prove persistent identity');
