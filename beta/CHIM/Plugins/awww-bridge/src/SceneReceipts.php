<?php
declare(strict_types=1);

namespace AwwwBridge;

use Chim\Core\DbManager\Database;
use Chim\Managers\PluginManager\Api\PluginContext;
use Doctrine\DBAL\ArrayParameterType;

/** Reads scoped native receipts by saved keys. CHIM's ordinary recent() limits rows before plugin filtering. */
final class SceneReceipts
{
    public static function indexPrefix(string $playthroughId): string
    {
        return 'receipt.' . $playthroughId . '.';
    }

    /**
     * @param array<string,true> $membership
     * @return array<int,array{eventId:int,playthroughId:string,gamets:int,charactersPresent:array,payload:array}>
     */
    public static function visible(PluginContext $context, string $playthroughId, array $membership): array
    {
        if ($membership === []) {
            return [];
        }
        $active = $context->core()->playthrough();
        if ($active === null || $active['id'] !== $playthroughId) {
            return [];
        }

        // Match the pinned CHIM reader's clock, expiry and status rules. Ambiguous keys fail closed.
        $rows = Database::getEntityManager()->getConnection()->fetchAllAssociative(
            <<<'SQL'
            SELECT witnessed.id, witnessed.gamets, witnessed.characters_present, witnessed.payload
            FROM (
                SELECT id, gamets, gametm, characters_present, payload,
                       count(*) OVER (PARTITION BY payload ->> 'event_key') AS copies
                FROM core_context_event
                WHERE playthrough_id = :playthrough AND event_type = :event_type
                  AND payload ->> 'event_key' IN (:keys)
                  AND (gamets, gametm) <= (:gamets, :gametm)
                  AND (expires_gamets IS NULL OR expires_gamets > :gamets)
                  AND (dialogue_status IS NULL OR dialogue_status = 'spoken')
            ) AS witnessed
            JOIN core_plugin_store AS receipt_key
              ON receipt_key.plugin_id = :plugin
             AND receipt_key.store_key = :prefix || (witnessed.payload ->> 'event_key')
             AND receipt_key.value = to_jsonb(witnessed.id)
            WHERE copies = 1
            ORDER BY witnessed.gamets DESC, witnessed.gametm DESC, witnessed.id DESC
            SQL,
            [
                'playthrough' => $playthroughId,
                'event_type' => AwwwBridgePlugin::EVENT_TYPE,
                'plugin' => $context->id(),
                'prefix' => self::indexPrefix($playthroughId),
                'keys' => array_keys($membership),
                'gamets' => $active['gamets'],
                'gametm' => $active['gametm'],
            ],
            ['keys' => ArrayParameterType::STRING],
        );
        $receipts = [];
        foreach ($rows as $row) {
            $participants = json_decode((string) $row['characters_present'], true);
            $payload = json_decode((string) $row['payload'], true);
            if (is_array($participants) && is_array($payload)) {
                $id = (int) $row['id'];
                $receipts[$id] = [
                    'eventId' => $id,
                    'playthroughId' => $playthroughId,
                    'gamets' => (int) $row['gamets'],
                    'charactersPresent' => $participants,
                    'payload' => $payload,
                ];
            }
        }

        return $receipts;
    }

    /** Keeps a concurrent native history edit from removing the receipt during acknowledgement. */
    public static function lockNative(string $playthroughId, int $eventId): bool
    {
        return Database::getEntityManager()->getConnection()->fetchOne(
            'SELECT id FROM core_context_event WHERE playthrough_id = ? AND event_type = ? AND id = ? FOR SHARE',
            [$playthroughId, AwwwBridgePlugin::EVENT_TYPE, $eventId],
        ) !== false;
    }

    /** A surviving pre-upgrade receipt reserves its key even outside the active save. */
    public static function hasNativeKey(string $playthroughId, string $key): bool
    {
        return Database::getEntityManager()->getConnection()->fetchOne(
            "SELECT 1 FROM core_context_event WHERE playthrough_id = ? AND event_type = ? AND payload ->> 'event_key' = ? LIMIT 1",
            [$playthroughId, AwwwBridgePlugin::EVENT_TYPE, $key],
        ) !== false;
    }
}
