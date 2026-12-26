<?php
declare(strict_types=1);

namespace AwwwBridge;

use Closure;
use Throwable;

/** A short, one-use handoff between the prompt hook and a game-bound proof route. */
final class FfProof
{
    private const PREFIX = 'chim-awww-bridge-proof-';
    private const PUBLISH_LOCK_BUDGET_NS = 8_000_000;

    public function __construct(
        private readonly ?string $directory = null,
        private readonly float $lifetimeSeconds = 0.5,
    ) {
    }

    public function begin(string $playthroughId, string $sessionId, string $rid, int $characterId): ?string
    {
        if ($playthroughId === '' || strlen($playthroughId) > 80 || $sessionId === '' || strlen($sessionId) > 80
            || !$this->validRid($rid) || $characterId < 1
            || $this->lifetimeSeconds <= 0 || $this->lifetimeSeconds > 2) {
            return null;
        }
        $directory = $this->directory ?? sys_get_temp_dir();
        if (!is_dir($directory) || !is_writable($directory)) {
            return null;
        }

        try {
            for ($attempt = 0; $attempt < 3; $attempt++) {
                $challenge = bin2hex(random_bytes(16));
                $path = $this->path($challenge);
                $handle = @fopen($path, 'x+b');
                if (!is_resource($handle)) {
                    continue;
                }
                if (!@chmod($path, 0600) || !flock($handle, LOCK_EX)) {
                    fclose($handle);
                    @unlink($path);
                    return null;
                }
                $record = [
                    'challenge' => $challenge,
                    'playthroughId' => $playthroughId,
                    'sessionId' => $sessionId,
                    'rid' => $rid,
                    'characterId' => $characterId,
                    'expiresAt' => microtime(true) + $this->lifetimeSeconds,
                    'state' => 'pending',
                    'marker' => null,
                ];
                $written = $this->write($handle, $record);
                flock($handle, LOCK_UN);
                fclose($handle);
                if ($written) {
                    return $challenge;
                }
                @unlink($path);
                return null;
            }
        } catch (Throwable) {
            return null;
        }

        return null;
    }

    /** @param array{playthrough_id?: mixed, session_id?: mixed} $game */
    public function complete(
        string $challenge,
        array $game,
        string $rid,
        int $characterId,
        string $marker,
        string $activePlaythroughId,
        string $activeSessionId
    ): bool
    {
        if (!$this->validChallenge($challenge) || !$this->validRid($rid) || !$this->validMarker($marker)
            || $characterId < 1 || $activePlaythroughId === '' || $activeSessionId === ''
            || ($game['playthrough_id'] ?? null) !== $activePlaythroughId
            || ($game['session_id'] ?? null) !== $activeSessionId) {
            return false;
        }

        return $this->mutate($challenge, static function (array $record) use ($rid, $characterId, $marker, $activePlaythroughId, $activeSessionId): array|false {
            if (($record['state'] ?? null) !== 'pending' || (float) ($record['expiresAt'] ?? 0) <= microtime(true)
                || ($record['playthroughId'] ?? null) !== $activePlaythroughId
                || ($record['sessionId'] ?? null) !== $activeSessionId
                || ($record['rid'] ?? null) !== $rid
                || ($record['characterId'] ?? null) !== $characterId) {
                return false;
            }
            $record['state'] = 'proven';
            $record['marker'] = $marker;

            return $record;
        });
    }

    /** Returns and consumes the marker once, after the proof callback has written it. */
    public function take(string $challenge, string $playthroughId, string $sessionId, string $rid, int $characterId): ?string
    {
        if (!$this->validChallenge($challenge) || !$this->validRid($rid) || $characterId < 1
            || $playthroughId === '' || $sessionId === '') {
            return null;
        }
        $path = $this->path($challenge);
        // Poll pending proofs without taking the callback's exclusive publication lock.
        $preview = @file_get_contents($path, false, null, 0, 2048);
        $snapshot = is_string($preview) ? json_decode($preview, true) : null;
        if (!is_array($snapshot) || ($snapshot['state'] ?? null) !== 'proven') {
            return null;
        }
        $handle = @fopen($path, 'r+b');
        if (!is_resource($handle)) {
            return null;
        }
        if (!flock($handle, LOCK_EX | LOCK_NB)) {
            fclose($handle);
            return null;
        }
        $record = $this->read($handle);
        $marker = null;
        $consumed = false;
        clearstatcache(true, $path);
        if (is_file($path) && is_array($record)
            && ($record['challenge'] ?? null) === $challenge
            && ($record['state'] ?? null) === 'proven'
            && (float) ($record['expiresAt'] ?? 0) > microtime(true)
            && ($record['playthroughId'] ?? null) === $playthroughId
            && ($record['sessionId'] ?? null) === $sessionId
            && ($record['rid'] ?? null) === $rid
            && ($record['characterId'] ?? null) === $characterId
            && is_string($record['marker'] ?? null)
            && $this->validMarker($record['marker'])) {
            $candidate = $record['marker'];
            $record['state'] = 'consumed';
            $record['marker'] = null;
            if ($this->write($handle, $record)) {
                $marker = $candidate;
                $consumed = true;
            }
        }
        flock($handle, LOCK_UN);
        fclose($handle);
        if ($consumed) {
            @unlink($path);
        }

        return $marker;
    }

    /** Remove the challenge name even when a callback still holds its old file handle. */
    public function cancel(string $challenge): void
    {
        if ($this->validChallenge($challenge)) {
            @unlink($this->path($challenge));
        }
    }

    private function mutate(string $challenge, Closure $change): bool
    {
        $path = $this->path($challenge);
        $handle = @fopen($path, 'r+b');
        if (!is_resource($handle)) {
            return false;
        }
        $deadline = hrtime(true) + self::PUBLISH_LOCK_BUDGET_NS;
        while (!flock($handle, LOCK_EX | LOCK_NB)) {
            usleep(500);
            if (hrtime(true) >= $deadline) {
                fclose($handle);
                return false;
            }
        }
        clearstatcache(true, $path);
        if (!is_file($path)) {
            fclose($handle);
            return false;
        }
        $record = $this->read($handle);
        $updated = is_array($record) && ($record['challenge'] ?? null) === $challenge ? $change($record) : false;
        $accepted = is_array($updated) && $this->write($handle, $updated);
        $expired = is_array($record) && (float) ($record['expiresAt'] ?? 0) <= microtime(true);
        if ($expired) {
            $record['state'] = 'expired';
            $record['marker'] = null;
            $this->write($handle, $record);
        }
        // A consumer may remove the file as soon as this lock is released.
        clearstatcache(true, $path);
        $published = $accepted && !$expired && is_file($path);
        flock($handle, LOCK_UN);
        fclose($handle);
        if ($expired) {
            @unlink($path);
        }

        return $published;
    }

    /** @return array<string, mixed>|null */
    private function read($handle): ?array
    {
        rewind($handle);
        $json = stream_get_contents($handle, 2048);
        if (!is_string($json) || $json === '') {
            return null;
        }
        $record = json_decode($json, true);

        return is_array($record) ? $record : null;
    }

    /** @param array<string, mixed> $record */
    private function write($handle, array $record): bool
    {
        $json = json_encode($record, JSON_UNESCAPED_SLASHES);
        if (!is_string($json) || strlen($json) > 2048) {
            return false;
        }
        rewind($handle);
        if (!ftruncate($handle, 0)) {
            return false;
        }
        $written = fwrite($handle, $json);

        return $written === strlen($json) && fflush($handle);
    }

    private function path(string $challenge): string
    {
        return ($this->directory ?? sys_get_temp_dir()) . DIRECTORY_SEPARATOR . self::PREFIX . $challenge . '.json';
    }

    private function validChallenge(string $challenge): bool
    {
        return preg_match('/\A[0-9a-f]{32}\z/', $challenge) === 1;
    }

    private function validRid(string $rid): bool
    {
        return preg_match('/\AFF[0-9A-F]{6}\z/', $rid) === 1;
    }

    private function validMarker(string $marker): bool
    {
        return preg_match('/\A[0-9a-f]{32}\z/', $marker) === 1 && $marker !== str_repeat('0', 32);
    }
}
