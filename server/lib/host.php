<?php
declare(strict_types=1);

interface AwwwHost
{
    public function enabled(): bool;
    public function repliesOn(): bool;
    public function mentionKisses(): bool;
    public function playerName(): string;
    public function resolveNpc(string $name): ?array;
    public function withNpcIntakeLock(int $npcId, Closure $process): array;
    public function readMemory(int $npcId): mixed;
    public function writeMemory(int $npcId, array $memory): bool;
    public function writeHistory(string $sentence, string $npcName, string $playerName): bool;
    public function nowReal(): int;
    public function log(string $code): void;
}
