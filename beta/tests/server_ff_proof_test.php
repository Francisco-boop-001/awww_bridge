<?php
declare(strict_types=1);

require dirname(__DIR__) . '/CHIM/Plugins/awww-bridge/src/FfProof.php';

function proofCheck(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL {$message}\n");
        exit(1);
    }
}

$directory = dirname(__DIR__) . '/artifacts/server-fixtures';
if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
    throw new RuntimeException('Could not create the isolated proof fixture directory.');
}

$scope = '11111111-1111-4111-8111-111111111111';
$session = '22222222-2222-4222-8222-222222222222';
$game = ['playthrough_id' => $scope, 'session_id' => $session];
$marker = 'abcdef0123456789abcdef0123456789';
$proof = new AwwwBridge\FfProof($directory, 1.0);
$challenge = $proof->begin($scope, $session, 'FF001234', 73);
proofCheck(is_string($challenge) && preg_match('/\A[0-9a-f]{32}\z/', $challenge) === 1, 'creates a bounded one-use challenge');
proofCheck(!$proof->complete($challenge, ['playthrough_id' => '33333333-3333-4333-8333-333333333333', 'session_id' => $session], 'FF001234', 73, $marker, $scope, $session), 'rejects a changed load');
proofCheck(!$proof->complete($challenge, ['playthrough_id' => $scope, 'session_id' => '44444444-4444-4444-8444-444444444444'], 'FF001234', 73, $marker, $scope, $session), 'rejects a changed session on the same playthrough');
proofCheck(!$proof->complete($challenge, $game, 'FF001234', 73, str_repeat('0', 32), $scope, $session), 'rejects an empty actor marker');
proofCheck($proof->complete($challenge, $game, 'FF001234', 73, $marker, $scope, $session), 'accepts the exact current actor proof');
proofCheck(!$proof->complete($challenge, $game, 'FF001234', 73, $marker, $scope, $session), 'rejects a replayed callback');
$preopened = fopen($directory . '/chim-awww-bridge-proof-' . $challenge . '.json', 'r+b');
proofCheck(is_resource($preopened) && $proof->take($challenge, $scope, '44444444-4444-4444-8444-444444444444', 'FF001234', 73) === null, 'rejects consumption under a changed session');
proofCheck($proof->take($challenge, $scope, $session, 'FF001234', 73) === $marker, 'returns the marker once to the waiting prompt');
if (is_resource($preopened)) {
    rewind($preopened);
    $consumed = json_decode((string) stream_get_contents($preopened), true);
    proofCheck(is_array($consumed) && $consumed['state'] === 'consumed' && $consumed['marker'] === null, 'clears proof state before unlinking');
    fclose($preopened);
}
proofCheck($proof->take($challenge, $scope, $session, 'FF001234', 73) === null, 'consumes the proof after one read');

$expiring = new AwwwBridge\FfProof($directory, 0.01);
$expiredChallenge = $expiring->begin($scope, $session, 'FF005678', 74);
usleep(20000);
proofCheck(is_string($expiredChallenge) && !$expiring->complete($expiredChallenge, $game, 'FF005678', 74, $marker, $scope, $session), 'rejects expired proof');

echo "server FF proof: 11 checks passed\n";
