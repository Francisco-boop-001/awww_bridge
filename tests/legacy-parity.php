<?php
declare(strict_types=1);

// Development-only differential test. The MO2 archive has no dependency on Legacy.
use Awww\Estrus\Scene;

if ($argc !== 2 || !is_file($argv[1] . '/server/lib/estrus.php')) {
    throw new RuntimeException('Pass the read-only legacy dev.27 source directory.');
}
require $argv[1] . '/server/lib/estrus.php';
require __DIR__ . '/../awww-estrus/src/Scene.php';

$checked = $accepted = $poses = 0;
$sets = [...AWWW_ESTRUS_LONG_SETS, ...AWWW_ESTRUS_SHORT_SETS, 'etc03','etc05','tentacle00','machine03'];
foreach ($sets as $set) {
    foreach (['s','e','z'] as $phase) {
        foreach (range(0,9) as $stage) {
            foreach (['','0','1','2','3','4','5','6','7','9','41','_',' '] as $variant) {
                $wire = 'Estrus_' . strtoupper($set) . '_' . $phase . $stage . $variant;
                $legacy = awwwEstrusScene($wire);
                $beta = Scene::parse($wire);
                $checked++;
                if ($legacy !== ($beta ? [$beta['set'], $beta['stage']] : null)) {
                    throw new RuntimeException("Scene classifier disagrees on {$wire}");
                }
                if (!$legacy) {
                    continue;
                }
                $accepted++;
                foreach ([true,false] as $active) {
                    $expected = awwwEstrusPose($set, $legacy[1], true, $active);
                    if (Scene::pose($set, $legacy[1], $active) !== $expected) {
                        throw new RuntimeException("Pose coverage changed for {$wire}");
                    }
                    if ($active && $expected !== null) {
                        $poses++;
                    }
                }
            }
        }
    }
}
if ($poses < 100 || $accepted < $poses || $accepted >= $checked) {
    throw new RuntimeException('Unexpectedly thin comparison.');
}
echo "PASS: $checked generated IDs, $accepted valid variants, $poses poses in both tenses.\n";
