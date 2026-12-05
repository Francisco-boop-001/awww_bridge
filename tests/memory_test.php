<?php
declare(strict_types=1);

$memoryFile = __DIR__ . '/../server/lib/memory.php';
if (is_file($memoryFile)) {
    require_once $memoryFile;
}

$refid = '000A2C94';
$e = ['v'=>2,'refid'=>$refid,'scenes'=>0,'last_end'=>'','last_mood'=>'','last_gamets'=>0,'last_real'=>0,'last_reply_real'=>0];
$g = ['scenes'=>4,'last_end'=>'left','last_mood'=>'content','last_gamets'=>500,'last_real'=>1000,'last_reply_real'=>1000] + $e;
check(awwwMemoryClassify(null, 600, $refid) === ['state'=>'first','memory'=>$e], 'first use');
check(awwwMemoryClassify($g, 600, $refid)['state'] === 'ok' && awwwMemoryClassify($g, 600, $refid)['memory'] === $g, 'ok keeps memory');
check(awwwMemoryClassify($g, 500, $refid)['state'] === 'duplicate', 'same game time');
check(awwwMemoryClassify($g, 499, $refid) === ['state'=>'reset','memory'=>$e], 'older save loaded');
check(awwwMemoryClassify('x', 600, $refid)['state'] === 'malformed' && awwwMemoryClassify(['v'=>3]+$g, 600, $refid)['state'] === 'malformed', 'malformed');
check(awwwMemoryClassify(['scenes'=>'4']+$g, 600, $refid)['state'] === 'malformed', 'wrong type is malformed');
check(awwwMemoryClassify(['last_end'=>'raw summary']+$g, 500, $refid)['state'] === 'malformed', 'invalid scene end cannot suppress a real scene as a duplicate');
check(awwwMemoryClassify(['last_gamets'=>-1]+$g, 600, $refid)['state'] === 'malformed', 'negative clocks are invalid');
check(awwwMemoryClassify(['last_real'=>-1]+$g, 600, $refid)['state'] === 'malformed', 'negative real clock is invalid');
check(awwwMemoryClassify(['last_mood'=>'raw summary']+$g, 600, $refid)['state'] === 'malformed', 'unrecognized mood is invalid');
check(awwwMemoryClassify(['raw'=>'fixture']+$g, 600, $refid)['memory'] == $g, 'only the documented memory fields are retained');
check(awwwMemoryClassify(['v'=>1]+$g, 500, $refid) === ['state'=>'reset','memory'=>$e], 'legacy memory cannot deduplicate a verified scene');
check(awwwMemoryClassify(['refid'=>'000A2C95']+$g, 500, $refid) === ['state'=>'reset','memory'=>$e], 'memory for a different ref cannot deduplicate a verified scene');
check(awwwMemoryClassify(['refid'=>'FF001749']+$g, 600, $refid)['state'] === 'malformed', 'invalid v2 actor binding is malformed');
$a = awwwMemoryAdvance($g, 'enough', '', 600, 2000, false);
check($a['scenes'] === 5 && $a['last_end'] === 'enough' && $a['last_mood'] === '' && $a['last_gamets'] === 600 && $a['last_real'] === 2000 && $a['last_reply_real'] === 1000, 'advance, no reply');
check(awwwMemoryAdvance($g, 'left', 'happy', 600, 2000, true)['last_reply_real'] === 2000, 'advance, replying');
$req = ['path'=>'request','end'=>'left','seconds'=>12,'counts'=>['gentle'=>3,'rough'=>0]];
$full = ['kind'=>'full','text'=>'x'];
check(awwwReplyWanted($req, $full, $g, 'ok', true, 1090), 'exactly 90 s later: allowed');
check(!awwwReplyWanted($req, $full, $g, 'ok', true, 1089), '89 s: cooldown');
check(!awwwReplyWanted($req, $full, $g, 'ok', false, 9999), 'replies off');
check(!awwwReplyWanted(['path'=>'log']+$req, $full, $g, 'ok', true, 9999), 'log path never replies');
check(!awwwReplyWanted($req, ['kind'=>'neutral','text'=>'x'], $g, 'ok', true, 9999), 'neutral opener never replies');
check(!awwwReplyWanted(['seconds'=>1]+$req, $full, $g, 'ok', true, 9999), 'pat-only under 2 s');
check(awwwReplyWanted(['seconds'=>1,'end'=>'enough']+$req, $full, $g, 'ok', true, 9999), 'under 2 s but enough');
check(awwwReplyWanted(['seconds'=>0,'counts'=>['gentle'=>0,'rough'=>0,'boops'=>1]]+$req, $full, $g, 'ok', true, 9999), 'click-only action scene replies');
check(!awwwReplyWanted($req, $full, $e, 'malformed', true, 9999), 'malformed memory: no reply this time');
check(awwwReplyWanted($req, $full, $e, 'first', true, 9999), 'first use replies');

$shortPatWithKiss = ['seconds' => 1, 'counts' => ['gentle' => 1, 'rough' => 0, 'kisses' => 1]] + $req;
check(!awwwReplyWanted($shortPatWithKiss, ['hasAction' => false] + $full, $g, 'ok', true, 9999), 'hidden kiss does not qualify a short pat');
check(awwwReplyWanted($shortPatWithKiss, ['hasAction' => true] + $full, $g, 'ok', true, 9999), 'rendered kiss qualifies a short pat');
