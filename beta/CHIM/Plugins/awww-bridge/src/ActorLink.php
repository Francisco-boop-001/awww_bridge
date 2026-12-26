<?php
declare(strict_types=1);

namespace AwwwBridge;

use Chim\Core\Entities\System\NpcActor;
use Chim\Managers\PluginManager\Api\PluginContext;

/** Read-only beta.1 link checks. Display names never select an actor. */
final class ActorLink
{
    /**
     * Resolves the full runtime reference and the unique inverse CHIM link.
     * Stable actor identities keep the canonical plugin and local form together.
     * FF identities still need independent actor-marker proof for recall.
     */
    public static function identity(PluginContext $context, int $characterId, string $rid): ?string
    {
        if ($characterId < 1 || preg_match('/\A[0-9A-F]{8}\z/', $rid) !== 1 || $rid === '00000000') {
            return null;
        }
        $profile = $context->core()->npcs()->byRid($rid);
        if (($profile['characterId'] ?? null) !== $characterId) {
            return null;
        }
        // The native reader exposes byRid(). The pinned inverse reader checks aliases.
        $links = NpcActor::findByCharacterId($characterId);
        if (count($links) !== 1 || $links[0]->getCharacterId() !== $characterId) {
            return null;
        }
        $plugin = $links[0]->getPlugin();
        $localId = strtoupper($links[0]->getRefId());
        if (str_starts_with($rid, 'FF')) {
            return $plugin === NpcActor::RUNTIME_PLUGIN && $localId === $rid ? $rid : null;
        }
        if ($plugin === NpcActor::RUNTIME_PLUGIN || preg_match('/\A[0-9A-F]{8}\z/', $localId) !== 1) {
            return null;
        }

        return $plugin . ':' . $localId;
    }

    public static function matches(PluginContext $context, int $characterId, string $rid, bool $isFf): bool
    {
        return $isFf === str_starts_with($rid, 'FF') && self::identity($context, $characterId, $rid) !== null;
    }
}
