<?php
declare(strict_types=1);

$intake = __DIR__ . '/../server/lib/intake.php';
if (is_file($intake)) {
    require_once $intake;
    require_once __DIR__ . '/fake_host.php';
}

function req(string $text, string $gamets = '600'): array
{
    return ['awww_scene', '1', $gamets, $text];
}

$pre = '(Context location: Whiterun)Dragonborn:';
$ok = '{"v":1,"formid":666772,"seconds":12,"name":"Lydia","raw":"v=1;end=left;mood=content;rel=follower;gentle=9;rough=0;kisses=0;french=0;pecks=0;pokes=0;pinches=0;boops=1;flicks=0;chin=0;lap=0;asleep=0"}';

$h = host(); check(awwwHandle(['inputtext','1','600','hi'], $h) === null && $h->codes === [], 'other types untouched');
check(awwwHandle([' AWWW_Scene ','1','600',$ok], $h)['code'] === 'accepted_history', 'type is trimmed and lower-cased');
$h = host(); $r = awwwHandle(req($ok), $h);
check($r === ['action'=>'stop','text'=>'','code'=>'accepted_history'], 'log path: history, stop');
check(count($h->history) === 1 && $h->memory[7]['scenes'] === 1 && $h->memory[7]['last_mood'] === 'content', 'one line, one memory');
$h = host(); $r = awwwHandle(req($pre . $ok), $h);
check($r['action'] === 'directive' && $r['code'] === 'accepted_reply' && $r['text'] === 'React briefly and in character to what Dova just did to you', 'request path: directive');
check(!str_contains($r['text'], ':') && $h->memory[7]['last_reply_real'] === $h->nowReal(), 'no colon; cooldown stamped');
check(awwwHandle(req($pre . $ok), $h)['code'] === 'duplicate' && count($h->history) === 1, 'same game time: duplicate');
check(awwwHandle(req($pre . $ok, '700'), $h)['code'] === 'accepted_history' && count($h->history) === 2, 'inside cooldown: history only');
$mj = str_replace(['Lydia','666772'], ['Mjoll','108178'], $ok);
check(awwwHandle(req($pre . $mj, '701'), $h)['code'] === 'accepted_reply', 'other NPC not silenced by cooldown');   // Review Focus 4
$h = host(); $h->enabledFlag = false;
check(awwwHandle(req($ok), $h) === ['action'=>'stop','text'=>'','code'=>'disabled'] && $h->history === [], 'disabled');
check(awwwHandle(req('{"v":1}'), host())['code'] === 'bad_payload', 'bad payload');
check(awwwHandle(['awww_scene','1','600'], host())['code'] === 'bad_payload', 'missing text field');
check(awwwHandle(req($ok, 'abc'), host())['code'] === 'bad_payload', 'non-numeric game time');
check(awwwHandle(req(str_replace('Lydia','Nobody',$ok)), host())['code'] === 'unknown_actor', 'unknown actor');
check(awwwHandle(req(str_replace('666772','666773',$ok)), host())['code'] === 'unknown_actor', 'form id mismatch');
$otherLydia = str_replace('666772', (string)0x050A2C94, $ok);
$h = host();
check(awwwHandle(req($otherLydia), $h)['code'] === 'unknown_actor' && $h->history === [] && $h->memory === [],
    'same-name actor with a different full ID leaves no history or memory');
$h = host();
awwwHandle(req($ok), $h);
check(($h->memory[7]['refid'] ?? null) === '000A2C94', 'accepted memory stores the verified full reference');
$h->npcs['Lydia']['refid'] = '0x050a2c94';
check(awwwHandle(req($otherLydia), $h)['code'] === 'accepted_history' && count($h->history) === 2 &&
    $h->memory[7]['scenes'] === 1 && ($h->memory[7]['refid'] ?? null) === '050A2C94',
    'same-name replacement starts a fresh memory even at the earlier actor\'s game timestamp');
check(awwwHandle(req($otherLydia), $h)['code'] === 'duplicate' && count($h->history) === 2,
    'a duplicate for the replacement still writes no additional history');

$h = host();
$h->memory[7] = ['v'=>1,'scenes'=>4,'last_end'=>'left','last_mood'=>'','last_gamets'=>600,'last_real'=>1,'last_reply_real'=>1];
check(awwwHandle(req($ok), $h)['code'] === 'accepted_history' && $h->memory[7]['scenes'] === 1 &&
    ($h->memory[7]['refid'] ?? null) === '000A2C94' && $h->memory[7]['last_reply_real'] === 0,
    'legacy memory cannot suppress or carry its scene count into a verified event');

$h = host(); check(awwwHandle(req(str_replace('gentle=9','gentle=0',str_replace('boops=1','boops=0',$ok))), $h)['code'] === 'accepted_nothing' && $h->history === [] && !isset($h->memory[7]), 'nothing countable');
$h = host(); $h->failHistory = true;
check(awwwHandle(req($pre . $ok), $h) === ['action'=>'stop','text'=>'','code'=>'internal_error'] && !isset($h->memory[7]), 'history write fails: no memory, no reply');
$h = host(); $h->failMemory = true;
check(awwwHandle(req($pre . $ok), $h) === ['action'=>'stop','text'=>'','code'=>'memory_write_failed'] && count($h->history) === 1, 'memory write fails: history stays, no reply');
$h = host(); $h->memory[7] = 'garbage'; $r = awwwHandle(req($pre . $ok), $h);
check($r['action'] === 'stop' && $r['code'] === 'bad_memory' && count($h->history) === 1 && $h->memory[7]['scenes'] === 1, 'malformed memory replaced, no reply');
$h = host(); $h->memory[7] = ['v'=>2,'refid'=>'000A2C94','scenes'=>4,'last_end'=>'left','last_mood'=>'','last_gamets'=>900,'last_real'=>1,'last_reply_real'=>1];
awwwHandle(req($ok, '600'), $h); check($h->memory[7]['scenes'] === 1, 'older save loaded: reset then counted');
foreach (['enabled','resolveNpc','withNpcIntakeLock','readMemory','writeHistory','writeMemory','playerName'] as $m) {
    $h = host(); $h->throwOn = $m; $r = awwwHandle(req($pre . $ok), $h);
    check($r['action'] === 'stop' && $r['code'] === 'internal_error', "exception in $m fails closed");
}
