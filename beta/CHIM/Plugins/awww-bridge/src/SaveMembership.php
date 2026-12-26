<?php
declare(strict_types=1);

namespace AwwwBridge;

use Chim\Managers\PluginManager\Api\PluginContext;

/** Proof of which recent receipt keys Skyrim carried into the active load. */
final class SaveMembership
{
    // Keep the complete load witness in a small, bounded game packet.
    public const MAX_KEYS = 112;
    private const STORE_KEY = 'active_save_membership';

    /** @return array<string,true>|null */
    public static function decode(mixed $packed): ?array
    {
        if (!is_string($packed) || strlen($packed) > self::MAX_KEYS * 32
            || strlen($packed) % 32 !== 0 || preg_match('/\A[0-9a-fA-F]*\z/', $packed) !== 1) {
            return null;
        }
        // Papyrus can return either case for an interned string.
        return array_fill_keys(str_split(strtolower($packed), 32), true);
    }

    /** @param array{playthrough_id:string,session_id:string} $scope @return array<string,true>|null */
    public static function read(PluginContext $context, array $scope): ?array
    {
        $record = $context->globalStore()->get(self::STORE_KEY);
        if (!is_array($record) || ($record['playthrough_id'] ?? null) !== $scope['playthrough_id']
            || ($record['session_id'] ?? null) !== $scope['session_id']) {
            return null;
        }

        return self::decode($record['keys'] ?? null);
    }

    /** @param array{playthrough_id:string,session_id:string} $scope @param array<string,true> $keys */
    public static function write(PluginContext $context, array $scope, array $keys): void
    {
        $recent = array_slice(array_keys($keys), -self::MAX_KEYS);
        // CHIM's save tick can alias distinct snapshots. Trust only the witness for this load.
        $context->globalStore()->set(self::STORE_KEY, $scope + ['keys' => implode('', $recent)]);
    }
}
