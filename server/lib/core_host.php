<?php
declare(strict_types=1);

require_once __DIR__ . '/host.php';
require_once __DIR__ . '/memory.php';
require_once __DIR__ . '/payload.php';

final class AwwwCoreHost implements AwwwHost
{
    private const NAMESPACE = 'awww_bridge';
    private const SEVEN_GAME_DAYS = 70000000;

    private NpcMaster $npcs;

    public function __construct(private array $request)
    {
        $this->npcs = new NpcMaster();
    }

    public function enabled(): bool
    {
        return chimGetGeneralSettingBool('awww_bridge_enabled', true);
    }

    public function repliesOn(): bool
    {
        return false;
    }

    public function mentionKisses(): bool
    {
        return chimGetGeneralSettingBool('awww_bridge_mention_kisses', true);
    }

    public function playerName(): string
    {
        return (string) ($GLOBALS['PLAYER_NAME'] ?? '');
    }

    public function resolveNpc(string $name): ?array
    {
        $row = $this->npcs->getByName($name);
        if (!is_array($row) || ($row['npc_name'] ?? null) !== $name || (int) ($row['id'] ?? 0) < 1) {
            return null;
        }
        return ['id' => (int) $row['id'], 'name' => $row['npc_name'], 'refid' => $row['refid'] ?? null];
    }

    public function withNpcIntakeLock(int $npcId, Closure $process): array
    {
        // A session lock serializes intake without rolling back history if the memory write fails.
        $db = $GLOBALS['db'];
        $key = "hashtextextended('awww_bridge:$npcId', 0)";
        $deadline = hrtime(true) + 2000000000;
        do {
            $result = $db->query("SELECT pg_try_advisory_lock($key)");
            if ($result === false) {
                throw new RuntimeException('intake_lock_failed');
            }
            if (pg_fetch_result($result, 0, 0) === 't') {
                try {
                    return $process();
                } finally {
                    $db->query("SELECT pg_advisory_unlock($key)");
                }
            }
            usleep(20000);
        } while (hrtime(true) < $deadline);

        throw new RuntimeException('intake_lock_timeout');
    }

    public function readMemory(int $npcId): mixed
    {
        try {
            return $this->npcs->getPluginData($npcId, self::NAMESPACE);
        } catch (UnexpectedValueException) {
            // Core distinguishes invalid JSON objects from missing data with this exception.
            return false;
        }
    }

    public function writeMemory(int $npcId, array $memory): bool
    {
        return $this->npcs->setPluginData($npcId, self::NAMESPACE, $memory);
    }

    public function writeHistory(string $sentence, string $npcName, string $playerName): bool
    {
        $clientTime = $this->request[1] ?? null;
        $gameTime = $this->request[2] ?? null;
        if (!is_string($clientTime) || !ctype_digit($clientTime) ||
            !is_string($gameTime) || !ctype_digit($gameTime) || (int) $gameTime < 5 ||
            $npcName === '' || $playerName === '' || str_contains($npcName . $playerName, '|')) {
            return false;
        }
        $id = logEvent(['infoaction', $clientTime, $gameTime, $sentence], "|$npcName|$playerName|", true);
        return (int) $id > 0;
    }

    public function nowReal(): int
    {
        return time();
    }

    public function log(string $code): void
    {
        Logger::info('awww_bridge ' . $code);
    }

    public function applyOutcome(array $outcome): never
    {
        terminate();
        exit;
    }

    public function promptContext(string $npcName): ?array
    {
        $gameTime = $this->request[2] ?? null;
        if (!$this->enabled() || !is_string($gameTime) || !ctype_digit($gameTime)) {
            return null;
        }
        $npc = $this->resolveNpc($npcName);
        $refid = awwwStableRefId($npc['refid'] ?? null);
        if ($npc === null || $refid === null) {
            return null;
        }

        $gamets = (int) $gameTime;
        $stored = awwwMemoryClassify($this->readMemory($npc['id']), $gamets, $refid);
        if (!in_array($stored['state'], ['ok', 'duplicate'], true)) {
            return null;
        }
        $memory = $stored['memory'];
        return [
            'memory' => $memory,
            'player' => $this->playerName(),
            'recentEnough' => $gamets - $memory['last_gamets'] <= self::SEVEN_GAME_DAYS &&
                $this->nowReal() - $memory['last_real'] > 600,
        ];
    }
}
