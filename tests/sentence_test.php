<?php
declare(strict_types=1);

$sentence = __DIR__ . '/../server/lib/sentence.php';
if (is_file($sentence)) {
    require_once $sentence;
}

function scene(array $over): array
{
    return array_replace_recursive([
        'end' => 'left',
        'mood' => '',
        'seconds' => 12,
        'counts' => [
            'gentle' => 0, 'rough' => 0, 'kisses' => 0, 'french' => 0,
            'pecks' => 0, 'pokes' => 0, 'pinches' => 0, 'boops' => 0,
            'flicks' => 0, 'chin' => 0, 'lap' => 0, 'asleep' => 0,
        ],
    ], $over);
}

$s = fn($o, $k = true) => awwwBuildSentence(scene($o), 'Lydia', 'Dova', $k);
check($s(['counts'=>['gentle'=>9]])['text'] === "Dova gently patted Lydia's head for a while.", 'pat, 5-30 s');
check($s(['counts'=>['gentle'=>1,'rough'=>3],'seconds'=>2])['text'] === "Dova roughly patted Lydia's head for a moment.", 'rough, under 5 s');
check($s(['counts'=>['gentle'=>9],'seconds'=>31,'mood'=>'Content'])['text'] === "Dova gently patted Lydia's head for a long while. Lydia seemed content.", 'mood, case-insensitive');
check($s(['counts'=>['gentle'=>2,'boops'=>1,'pokes'=>1]])['text'] === "Dova gently patted Lydia's head for a while, booped Lydia's nose and poked Lydia's cheek.", 'joiners');
check($s(['counts'=>['boops'=>1]])['text'] === "Dova booped Lydia's nose.", 'action opens when no pat');
check($s(['counts'=>['boops'=>1,'pokes'=>1,'pinches'=>1,'flicks'=>1]])['text'] === "Dova booped Lydia's nose, poked Lydia's cheek and pinched Lydia's cheek.", 'at most three actions');
check($s(['counts'=>['pecks'=>2]])['text'] === 'Dova kissed Lydia.', 'pecks are the kiss clause');
check($s(['counts'=>['kisses'=>1,'chin'=>1]], false)['kind'] === 'nothing', 'kiss-only, kisses off, left');
check($s(['counts'=>['kisses'=>1],'end'=>'enough'], false)['text'] === 'Dova kept touching Lydia. Lydia had enough and pulled away.', 'kisses off, enough: neutral');
check($s([])['kind'] === 'nothing', 'all zero, left');
check($s(['end'=>'fight'])['text'] === 'Dova kept touching Lydia. Lydia had enough and looked ready to settle it with fists.', 'all zero, fight');
check($s(['end'=>'fight'])['kind'] === 'neutral' && $s(['counts'=>['gentle'=>1]])['kind'] === 'full', 'kinds');
check($s(['counts'=>['gentle'=>3],'end'=>'cut'])['kind'] === 'nothing', 'cut');
check($s(['counts'=>['gentle'=>3,'asleep'=>1]])['kind'] === 'nothing', 'asleep');
check($s(['counts'=>['gentle'=>3,'lap'=>1]])['text'] === "Dova gently patted Lydia's head while Lydia lay with Lydia's head in Dova's lap.", 'lap replaces duration');
check($s(['counts'=>['kisses'=>1,'lap'=>1]])['text'] === "Dova kissed Lydia while Lydia lay with Lydia's head in Dova's lap.", 'lap on an action clause');
check($s(['counts'=>['gentle'=>3],'mood'=>'kissing'])['text'] === "Dova gently patted Lydia's head for a while.", 'action mood adds nothing');
check($s(['counts'=>['gentle'=>3],'mood'=>'giggling'])['text'] === "Dova gently patted Lydia's head for a while. Lydia was giggling.", 'was-form');
check(awwwBuildSentence(scene(['counts'=>['gentle'=>3]]), "J'zargo", 'Dova', true)['text'] === "Dova gently patted J'zargo's head for a while.", 'apostrophe name'); // Review Focus 2
$long = str_repeat('N', 80);
$r = awwwBuildSentence(scene(['counts'=>['gentle'=>1,'boops'=>1,'pokes'=>1,'pinches'=>1],'mood'=>'content']), $long, 'Dova', true);
check(strlen($r['text']) <= 300 && str_ends_with($r['text'], '.'), 'over-length drops whole clauses');
check(awwwBuildSentence(scene(['counts'=>['gentle'=>1]]), str_repeat('N', 80), str_repeat('P', 250), true)['kind'] === 'nothing', 'cannot fit: nothing');
$m = ['v'=>1,'scenes'=>1,'last_end'=>'left','last_mood'=>'content'];
check(awwwPromptLine($m, 'Dova', true) === 'Dova has fussed over you playfully (head pats and the like) once; last time you seemed content', 'prompt, once');
check(str_contains(awwwPromptLine(['scenes'=>2,'last_end'=>'enough','last_mood'=>'']+$m, 'Dova', true), 'twice; last time you had enough of it'), 'twice, enough');
check(str_ends_with(awwwPromptLine(['scenes'=>5,'last_mood'=>'giggling']+$m, 'Dova', true), 'several times; last time you were giggling'), 'several, were-form');
check(str_ends_with(awwwPromptLine(['last_mood'=>'']+$m, 'Dova', true), 'once'), 'no tail');
check(awwwPromptLine($m, 'Dova', false) === '' && awwwPromptLine(['scenes'=>0]+$m, 'Dova', true) === '', 'absent');

check(awwwPromptLine($m, str_repeat('é', 200), true) === '', 'prompt is omitted when the base exceeds 200 characters');

// Reply eligibility depends on the clauses that survived rendering.
$withKiss = $s(['counts' => ['gentle' => 1, 'kisses' => 1], 'seconds' => 1]);
$withoutKiss = $s(['counts' => ['gentle' => 1, 'kisses' => 1], 'seconds' => 1], false);
check(($withKiss['hasAction'] ?? null) === true && ($withoutKiss['hasAction'] ?? null) === false, 'only rendered action clauses count for a short pat');
