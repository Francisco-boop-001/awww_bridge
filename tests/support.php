<?php
declare(strict_types=1);

$checks = 0;
$failures = [];

function check(bool $cond, string $label): void
{
    global $checks, $failures;
    $checks++;
    if (!$cond) {
        $failures[] = $label;
    }
}
