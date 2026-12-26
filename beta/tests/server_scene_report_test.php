<?php
declare(strict_types=1);

$sceneReportPath = dirname(__DIR__) . '/CHIM/Plugins/awww-bridge/src/SceneReport.php';
require $sceneReportPath;

function check(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL {$message}\n");
        exit(1);
    }
}

$report = 'v=1;end=left;mood=bashful;rel=private_fixture;gentle=10;rough=0;kisses=0;french=0;pecks=0;pokes=0;pinches=0;boops=0;flicks=0;chin=0;lap=0;asleep=0';
$parsed = AwwwBridge\SceneReport::parse($report);
check(is_array($parsed), 'accepts the exact Awww v1 report body');
check($parsed['end'] === 'left' && $parsed['mood'] === 'bashful', 'keeps recognized scene facts');
check($parsed['counts']['gentle'] === 10 && $parsed['counts']['boops'] === 0, 'normalizes typed counts');
check(!array_key_exists('rel', $parsed) && !str_contains(json_encode($parsed), 'private_fixture'), 'does not retain raw relationship data');

$unknownMood = str_replace('mood=bashful', 'mood=translated label', $report);
$unknown = AwwwBridge\SceneReport::parse($unknownMood);
check(is_array($unknown) && $unknown['mood'] === '', 'drops unrecognized mood text');
check(AwwwBridge\SceneReport::parse(str_replace(';asleep=0', '', $report)) === null, 'rejects incomplete reports');
check(AwwwBridge\SceneReport::parse($report . ';extra=1') === null, 'rejects appended report fields');
check(AwwwBridge\SceneReport::parse(str_repeat('x', 4097)) === null, 'rejects oversized reports');

$kissReport = str_replace('kisses=0', 'kisses=2', str_replace('gentle=10', 'gentle=0', $report));
$kissScene = AwwwBridge\SceneReport::parse($kissReport);
check(is_array($kissScene), 'accepts normalized kiss counts');
$withoutKisses = AwwwBridge\SceneReport::forStorage($kissScene, false);
check($withoutKisses['counts']['kisses'] === 0, 'recording preference removes kiss details before storage');
$counts = AwwwBridge\SceneReport::decodeCounts(AwwwBridge\SceneReport::encodeCounts($kissScene['counts']));
check($counts === $kissScene['counts'], 'round-trips only the fixed count vector');
check(!str_contains((string) AwwwBridge\SceneReport::summary($withoutKisses, 8), 'kiss'), 'private summary respects the wording preference');
$mixed = AwwwBridge\SceneReport::parse(str_replace(['gentle=10', 'rough=0'], ['gentle=2', 'rough=3'], $report));
$mixedSummary = AwwwBridge\SceneReport::summary($mixed, 8);
check(is_string($mixedSummary) && str_contains($mixedSummary, '2 gentle and 3 rough head pats'), 'keeps mixed pat counts accurate');
$singular = AwwwBridge\SceneReport::parse(str_replace(['gentle=10', 'rough=0', 'kisses=0', 'boops=0'], ['gentle=1', 'rough=0', 'kisses=1', 'boops=1'], $report));
$singularSummary = AwwwBridge\SceneReport::summary($singular, 8);
check(is_string($singularSummary) && str_contains($singularSummary, '1 gentle head pat') && str_contains($singularSummary, '1 nose boop') && str_contains($singularSummary, '1 kiss'), 'uses correct singular wording');

$withdrawal = AwwwBridge\SceneReport::parse(str_replace(['left', 'gentle=10'], ['enough', 'gentle=0'], $report));
$withdrawalLine = AwwwBridge\SceneReport::summary($withdrawal, 4);
check(is_string($withdrawalLine) && str_contains($withdrawalLine, 'pulled away'), 'preserves withdrawal without invented affection');
check(AwwwBridge\SceneReport::reminder([$withdrawalLine]) === $withdrawalLine, 'recall retains the ending as the complete factual observation');
$fight = AwwwBridge\SceneReport::parse(str_replace(
    ['left', 'bashful', 'gentle=10', 'rough=0', 'pinches=0', 'flicks=0'],
    ['fight', 'furious', 'gentle=2', 'rough=2', 'pinches=2', 'flicks=2'],
    $report
));
$fightLine = AwwwBridge\SceneReport::summary($fight, 60);
check(is_string($fightLine) && str_contains($fightLine, 'ready to fight'), 'keeps the actual ending of a longer scene');
check(AwwwBridge\SceneReport::reminder([$fightLine, $fightLine, $fightLine]) === $fightLine,
    'a fuller history cannot make the newest valid observation disappear');
check(AwwwBridge\SceneReport::reminder([str_repeat('a', 201), $fightLine]) === $fightLine,
    'a malformed oversized observation cannot hide an older valid one');
echo "server scene report: 18 checks passed\n";
