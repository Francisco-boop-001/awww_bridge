<?php
declare(strict_types=1);

namespace AwwwBridge;

use Closure;
use RuntimeException;

require dirname(__DIR__) . '/CHIM/Plugins/awww-bridge/src/FfProof.php';

// Run a competing action at an exact file operation, while using real file locks.
function flock($handle, int $operation): bool
{
    $locked = \flock($handle, $operation);
    $afterUnlock = $GLOBALS['awwwAfterUnlock'] ?? null;
    if ($locked && $operation === LOCK_UN && $afterUnlock instanceof Closure) {
        unset($GLOBALS['awwwAfterUnlock']);
        $afterUnlock();
    }

    return $locked;
}

function fflush($handle): bool
{
    $flushed = \fflush($handle);
    $afterFlush = $GLOBALS['awwwAfterFlush'] ?? null;
    if ($flushed && $afterFlush instanceof Closure) {
        unset($GLOBALS['awwwAfterFlush']);
        $afterFlush();
    }

    return $flushed;
}

$proof = new FfProof(lifetimeSeconds: 2.0);
$playthrough = '11111111-1111-4111-8111-111111111111';
$session = '22222222-2222-4222-8222-222222222222';
$game = ['playthrough_id' => $playthrough, 'session_id' => $session];
$rid = 'FF001234';
$actor = 73;
$marker = str_repeat('a', 32);
$challenge = $proof->begin($playthrough, $session, $rid, $actor);
if ($challenge === null) {
    throw new RuntimeException('Could not initialize the publication fixture.');
}
try {
    $consumed = null;
    $GLOBALS['awwwAfterUnlock'] = function () use ($proof, $challenge, $playthrough, $session, $rid, $actor, &$consumed): void {
        $consumed = $proof->take($challenge, $playthrough, $session, $rid, $actor);
    };
    $acknowledged = $proof->complete($challenge, $game, $rid, $actor, $marker, $playthrough, $session);
    if (!$acknowledged || $consumed !== $marker || $proof->take($challenge, $playthrough, $session, $rid, $actor) !== null) {
        throw new RuntimeException('Immediate legitimate consumption must preserve acknowledgement.');
    }
} finally {
    unset($GLOBALS['awwwAfterUnlock']);
    $proof->cancel($challenge);
}

$challenge = $proof->begin($playthrough, $session, $rid, $actor);
if ($challenge === null) {
    throw new RuntimeException('Could not initialize the cancellation fixture.');
}
try {
    $GLOBALS['awwwAfterFlush'] = static function () use ($proof, $challenge): void {
        $proof->cancel($challenge);
    };
    if ($proof->complete($challenge, $game, $rid, $actor, $marker, $playthrough, $session)
        || $proof->take($challenge, $playthrough, $session, $rid, $actor) !== null) {
        throw new RuntimeException('Cancellation before publication must prevent acknowledgement.');
    }
} finally {
    unset($GLOBALS['awwwAfterFlush']);
    $proof->cancel($challenge);
}

echo "server FF publication: 2 interleavings passed\n";
