<?php
declare(strict_types=1);

require __DIR__ . '/support.php';

foreach (glob(__DIR__ . '/*_test.php') as $testFile) {
    try {
        require $testFile;
    } catch (Throwable $error) {
        $message = str_replace(["\r", "\n"], ' ', $error->getMessage());
        $failures[] = basename($testFile) . ': ' . $message;
    }
}

foreach ($failures as $label) {
    fwrite(STDERR, "FAIL $label\n");
}
if ($failures !== []) {
    exit(1);
}
echo "OK $checks checks\n";
