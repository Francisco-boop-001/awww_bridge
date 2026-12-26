<?php
declare(strict_types=1);

namespace Awww\Estrus;

use Chim\Managers\PluginManager\Api\PluginContext;

/** One bounded save-aware ledger. A restored snapshot is inert in every other load. */
class Storage
{
    private const KEY = 'encounters_v1';

    public function __construct(private readonly PluginContext $context) {}

    // CoreService::playthrough() lacks the load ID. This read mirrors beta.1 PlaythroughDAO::findActiveSession().
    private function session(): ?array
    {
        $row = $this->context->database()->fetchOne(
            'SELECT playthrough_id, companion_comment_session AS session_id FROM core_playthrough WHERE active'
        );
        return is_string($row['playthrough_id'] ?? null) && $row['playthrough_id'] !== ''
            && is_string($row['session_id'] ?? null) && $row['session_id'] !== '' ? $row : null;
    }

    public static function matches(array $ledger, ?array $scope): bool
    {
        return $scope !== null && isset($ledger['p'], $ledger['s'])
            && $ledger['p'] === ($scope['playthrough_id'] ?? null) && $ledger['s'] === ($scope['session_id'] ?? null);
    }

    public function read(): ?array
    {
        $saved = $this->context->saveStore()->get(self::KEY);
        return is_array($saved) && self::matches($saved, $this->session()) ? $saved : null;
    }

    public function current(array $ledger): bool
    {
        return self::matches($ledger, $this->session());
    }

    /** HostDatabase and HostSaveStore use the same DBAL connection. Never wait for the game under this lock. */
    public function edit(callable $change): mixed
    {
        $db = $this->context->database();
        try {
            return $db->transactional(function () use ($db, $change) {
                $db->fetchOne("SELECT pg_advisory_xact_lock(hashtext('awww-estrus'), 1)");
                $scope = $this->session();
                if ($scope === null) {
                    return null;
                }
                $store = $this->context->saveStore();
                $saved = $store->get(self::KEY);
                $ledger = is_array($saved) && self::matches($saved, $scope) ? $saved : [
                    'p' => $scope['playthrough_id'], 's' => $scope['session_id'],
                    'run' => 0, 'current' => null, 'members' => [],
                ];
                $before = $ledger;
                $result = $change($ledger);
                if ($before !== $ledger) {
                    $store->set(self::KEY, $ledger);
                }
                // set() takes the timeline lock. If a load won first, roll the entire transaction back.
                if (!$this->current($ledger)) {
                    throw new LoadChanged();
                }
                return $result;
            });
        } catch (LoadChanged) {
            return null;
        }
    }

    public function actor(string $rid): ?array
    {
        return $this->context->core()->npcs()->byRid($rid);
    }

    public function party(): array
    {
        $core = $this->context->core();
        $party = $core->party();
        if ($party || !($scope = $core->playthrough())) {
            return $party;
        }
        // InteractDelivery::recordContext creates a synthetic player.action with no party.
        // Skip only those rows. Never look past a real report, including an empty party.
        $types = ['ambient_dialogue','menu_dialogue','location','npc.action','player.action','time.skip'];
        $events = \Chim\Core\Entities\System\ContextEvent::findHappened(
            $scope['id'], $scope['gamets'], $scope['gametm'], null, 12, $types);
        foreach ($events as $index=>$event) {
            $roster = $event->getParty();
            if (!$roster && $event->getEventType()==='player.action' && ($event->getPayload()['action'] ?? null)==='interact') {
                continue;
            }
            if ($index > 0) {
                [$allowed] = \Chim\Managers\Diary\WaitDiaries::nativeParty($roster);
                foreach ($roster as $who) {
                    if (in_array($who['character_id'] ?? null,$allowed,true)) {
                        $party[] = ['characterId'=>$who['character_id'], 'rid'=>$who['rid']];
                    }
                }
            }
            break;
        }
        return $party;
    }

    public static function signed(string $rid): int
    {
        $number = hexdec($rid);
        return $number > 2147483647 ? $number - 4294967296 : $number;
    }

    /** The early request hook has no roster or request ID. Consult the one admitted player root.
     * CHIM also labels one-to-one conversations multichat. Only a rechat_roster proves a group. */
    public function directReply(?string $requestId, array $scope, string $chain, string $rid, int $id): bool
    {
        $row = $this->context->database()->fetchOne(
            "SELECT request_id, count(*) OVER () AS roots, request_payload->'rechat_roster' AS roster, "
            . "request_payload->>'playthrough_id' AS playthrough_id, request_payload->>'session_id' AS session_id "
            . "FROM core_dialogue_request WHERE chain_id = ? AND upper(listener_rid) = ? AND listener_character_id = ? "
            . "AND speaker_rid = '00000014' AND input_mode IN ('standard','voice') AND cancelled_at IS NULL LIMIT 1",
            [$chain,$rid,$id]);
        return self::matches($scope,$row) && (int)($row['roots'] ?? 0) === 1 && !isset($row['roster'])
            && ($requestId === null || $requestId === $row['request_id']);
    }

    public function placed(int $ref): ?int
    {
        if ($ref < -2147483648 || $ref > 2147483647 || ($ref >= -16777216 && $ref <= 0) || $ref === 20) {
            return null;
        }
        $rid = sprintf('%08X', $ref & 0xffffffff);
        $id = $this->resolve($rid);
        if ($id === null) {
            return null;
        }
        $found = false;
        foreach ($this->party() as $member) {
            $sameId = ($member['characterId'] ?? null) === $id;
            $sameRef = strtoupper($member['rid'] ?? '') === $rid;
            if ($sameId !== $sameRef || ($sameId && $found)) {
                return null;
            }
            $found = $found || $sameId;
        }
        return $found ? $id : null;
    }

    public function resolve(string $rid): ?int
    {
        $actor = $this->actor($rid);
        // byRid is the runtime resolver. A newest-event RID can be absent, but cannot contradict it.
        if (!is_int($actor['characterId'] ?? null) || $actor['characterId'] < 1
            || ($actor['isChild'] ?? null) !== false || ($actor['isDead'] ?? null) !== false
            || (isset($actor['rid']) && strtoupper($actor['rid']) !== $rid)) {
            return null;
        }
        return $actor['characterId'];
    }
}

final class LoadChanged extends \RuntimeException {}
