<?php
declare(strict_types=1);

final class FakeHost implements AwwwHost
{
    public array $npcs = [];
    public array $memory = [];
    public array $history = [];
    public array $codes = [];
    public bool $enabledFlag = true;
    public bool $repliesFlag = true;
    public bool $kissesFlag = true;
    public bool $failHistory = false;
    public bool $failMemory = false;
    public string $throwOn = '';

    private function failWhenAsked(string $method): void
    {
        if ($this->throwOn === $method) {
            throw new RuntimeException($method);
        }
    }

    public function enabled(): bool
    {
        $this->failWhenAsked(__FUNCTION__);
        return $this->enabledFlag;
    }

    public function repliesOn(): bool
    {
        $this->failWhenAsked(__FUNCTION__);
        return $this->repliesFlag;
    }

    public function mentionKisses(): bool
    {
        $this->failWhenAsked(__FUNCTION__);
        return $this->kissesFlag;
    }

    public function playerName(): string
    {
        $this->failWhenAsked(__FUNCTION__);
        return 'Dova';
    }

    public function resolveNpc(string $name): ?array
    {
        $this->failWhenAsked(__FUNCTION__);
        return $this->npcs[$name] ?? null;
    }

    public function withNpcIntakeLock(int $npcId, Closure $process): array
    {
        $this->failWhenAsked(__FUNCTION__);
        return $process();
    }

    public function readMemory(int $npcId): mixed
    {
        $this->failWhenAsked(__FUNCTION__);
        return $this->memory[$npcId] ?? null;
    }

    public function writeMemory(int $npcId, array $memory): bool
    {
        $this->failWhenAsked(__FUNCTION__);
        if ($this->failMemory) {
            return false;
        }
        $this->memory[$npcId] = $memory;
        return true;
    }

    public function writeHistory(string $sentence, string $npcName, string $playerName): bool
    {
        $this->failWhenAsked(__FUNCTION__);
        if ($this->failHistory) {
            return false;
        }
        $this->history[] = [$sentence, $npcName, $playerName];
        return true;
    }

    public function nowReal(): int
    {
        $this->failWhenAsked(__FUNCTION__);
        return 100000;
    }

    public function log(string $code): void
    {
        $this->failWhenAsked(__FUNCTION__);
        $this->codes[] = $code;
    }
}

function host(): FakeHost
{
    $host = new FakeHost();
    $host->npcs = [
        'Lydia' => ['id' => 7, 'name' => 'Lydia', 'refid' => '000A2C94'],
        'Mjoll' => ['id' => 8, 'name' => 'Mjoll', 'refid' => '0001A692'],
    ];
    return $host;
}
