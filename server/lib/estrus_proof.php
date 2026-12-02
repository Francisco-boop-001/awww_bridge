<?php
declare(strict_types=1);

const AWWW_ESTRUS_PROOF_MS = 2200;

function awwwEstrusProofPath(string $challenge): string
{
    return sys_get_temp_dir() . '/awww-estrus-' . hash('sha256', __DIR__ . $challenge);
}

function awwwEstrusProofDigest(string $name, string $ref, array $scope, string $encounter): string
{
    return hash('sha256', "$name|$ref|{$scope['load']}|$encounter");
}

function awwwEstrusRequestProof(string $name, string $ref, array $scope, string $encounter): bool
{
    $challenge = bin2hex(random_bytes(16));
    $path = awwwEstrusProofPath($challenge);
    $file = @fopen($path, 'x+b');
    if ($file === false) {
        return false;
    }
    $ignoreAbort = ignore_user_abort(true);
    try {
        $digest = awwwEstrusProofDigest($name, $ref, $scope, $encounter);
        if (!@chmod($path, 0600) || fwrite($file, $digest) !== strlen($digest) || !fflush($file)) {
            return false;
        }

        // Stock CHIM runs streamed ExtCmd lines while this dialogue request is open.
        echo "$name|command|ExtCmdAwwwEstrusListener_Proof@$challenge\r\n";
        if (ob_get_level() > 0) {
            @ob_flush();
        }
        flush();
        $deadline = hrtime(true) + AWWW_ESTRUS_PROOF_MS * 1_000_000;
        do {
            rewind($file);
            if (fread($file, 65) === $digest . '+') {
                return true;
            }
            usleep(25_000);
        } while (hrtime(true) < $deadline && !connection_aborted());
        return false;
    } finally {
        fclose($file);
        @unlink($path);
        ignore_user_abort((bool) $ignoreAbort);
    }
}

function awwwEstrusAcceptProof(string $challenge, string $name, string $ref, array $scope, string $encounter): void
{
    $file = @fopen(awwwEstrusProofPath($challenge), 'r+b');
    if ($file === false) {
        return;
    }
    try {
        if (!flock($file, LOCK_EX | LOCK_NB)) {
            return;
        }
        $stat = fstat($file);
        if ($stat === false || $stat['size'] !== 64 || time() - $stat['mtime'] > 3 ||
            fread($file, 65) !== awwwEstrusProofDigest($name, $ref, $scope, $encounter)) {
            return;
        }
        // A second response sees 65 bytes and has nothing to claim.
        fwrite($file, '+');
        fflush($file);
    } finally {
        fclose($file);
    }
}
