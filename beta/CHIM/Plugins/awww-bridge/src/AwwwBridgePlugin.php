<?php
declare(strict_types=1);

namespace AwwwBridge;

use Chim\Core\Entities\System\Playthrough;
use Chim\Managers\PluginManager\Api\Core\CoreService;
use Chim\Managers\PluginManager\Api\Hooks;
use Chim\Managers\PluginManager\Api\Payload\ApiResponse;
use Chim\Managers\PluginManager\Api\Payload\ContextSectionsPayload;
use Chim\Managers\PluginManager\Api\Payload\GameEventPayload;
use Chim\Managers\PluginManager\Api\PluginContext;
use Chim\Managers\PluginManager\Api\PluginInterface;
use Chim\Managers\PluginManager\Api\PluginRegistrar;
use Chim\Managers\PluginManager\Api\PluginRoute;
use Chim\Managers\PluginManager\Api\TurnKind;
use Chim\Managers\PluginManager\GameBridge;
use Throwable;

final class AwwwBridgePlugin implements PluginInterface
{
    public const EVENT_NAME = 'scene_receipt';
    public const EVENT_TYPE = 'plugin.awww-bridge.scene_receipt';
    private const PROMPT_BUDGET_NS = 200_000_000;

    public function register(PluginRegistrar $registrar): void
    {
        $context = $registrar->context();
        $binding = new TurnBinding();

        $registrar->filter(Hooks::DIALOGUE_REQUEST_RECEIVED, [$binding, 'observe']);
        $registrar->filter(Hooks::GAME_EVENT_RECEIVED, static function (GameEventPayload $event): GameEventPayload {
            return ($event->event['event_type'] ?? null) === self::EVENT_TYPE ? $event->drop() : $event;
        });
        $registrar->promptSection(
            'awww_memory',
            fn (ContextSectionsPayload $payload): array => $this->remember($context, $binding, $payload),
            after: 'character',
            turnKinds: [TurnKind::PLAYER],
        );
        $registrar->route('POST', 'timeline', fn (PluginRoute $route): ApiResponse => $this->timeline($context, $route));
        $registrar->route('POST', 'touch', fn (PluginRoute $route): ApiResponse => $this->touch($context, $route));
        $registrar->route('POST', 'proof', fn (PluginRoute $route): ApiResponse => $this->proof($context, $route));
        $registrar->route('GET', 'journal', fn (PluginRoute $route): ApiResponse => $this->journal($context, $route));
        $registrar->service('department', new DepartmentOverview($context));
    }

    private function timeline(PluginContext $context, PluginRoute $route): ApiResponse
    {
        if (!$route->fromGame()) {
            return new ApiResponse(403, ['status' => 'refused', 'reason' => 'game_route_required']);
        }
        $scope = $this->currentGameScope($context, $route->game);
        if ($scope === null) {
            return new ApiResponse(409, ['status' => 'refused', 'reason' => 'changed_load']);
        }
        $data = $route->json();
        $keys = $data !== null && $this->hasExactKeys($data, ['keys']) ? SaveMembership::decode($data['keys']) : null;
        if ($keys === null) {
            return new ApiResponse(400, ['status' => 'refused', 'reason' => 'invalid_save_witness']);
        }

        return $this->writeInLoad($scope, function () use ($context, $scope, $keys): ApiResponse {
            // Only the first witness opens this load. A delayed copy cannot erase newly recorded scenes.
            if (SaveMembership::read($context, $scope) === null) {
                SaveMembership::write($context, $scope, $keys);
            }

            return new ApiResponse(200, ['status' => 'witnessed']);
        });
    }

    private function touch(PluginContext $context, PluginRoute $route): ApiResponse
    {
        if (!$route->fromGame()) {
            return new ApiResponse(403, ['status' => 'refused', 'reason' => 'game_route_required']);
        }
        $scope = $this->currentGameScope($context, $route->game);
        if ($scope === null) {
            return new ApiResponse(409, ['status' => 'refused', 'reason' => 'changed_load']);
        }
        if ($context->setting('record_scenes') !== true) {
            return new ApiResponse(200, ['status' => 'ignored', 'reason' => 'recording_disabled']);
        }

        $data = $route->json();
        if ($data === null || !$this->hasExactKeys($data, ['form_id', 'seconds', 'report', 'event_key', 'marker'])
            || !is_int($data['form_id']) || $data['form_id'] < -2147483648 || $data['form_id'] > 2147483647
            || !is_int($data['seconds']) || $data['seconds'] < 0 || $data['seconds'] > 3600
            || !is_string($data['report']) || !is_string($data['event_key'])
            || preg_match('/\A[0-9a-fA-F]{32}\z/', $data['event_key']) !== 1
            || !is_string($data['marker'])) {
            return new ApiResponse(400, ['status' => 'refused', 'reason' => 'invalid_body']);
        }
        $data['marker'] = strtolower($data['marker']);
        $rid = $this->runtimeId($data['form_id']);
        if ($rid === null) {
            return new ApiResponse(400, ['status' => 'refused', 'reason' => 'invalid_reference']);
        }
        $isFf = str_starts_with($rid, 'FF');
        if (($isFf && (preg_match('/\A[0-9a-f]{32}\z/', $data['marker']) !== 1 || $data['marker'] === str_repeat('0', 32)))
            || (!$isFf && $data['marker'] !== '')) {
            return new ApiResponse(400, ['status' => 'refused', 'reason' => 'invalid_marker']);
        }
        $scene = SceneReport::parse($data['report']);
        if ($scene === null) {
            return new ApiResponse(400, ['status' => 'refused', 'reason' => 'invalid_report']);
        }
        $scene = SceneReport::forStorage($scene, $context->setting('mention_kisses') === true);
        if (SceneReport::summary($scene, $data['seconds']) === null) {
            return new ApiResponse(200, ['status' => 'ignored', 'reason' => 'no_journal_value']);
        }

        $npc = $context->core()->npcs()->byRid($rid);
        if ($npc === null || !is_int($npc['characterId'] ?? null) || $npc['characterId'] < 1) {
            return new ApiResponse(404, ['status' => 'refused', 'reason' => 'actor_not_registered']);
        }
        $characterId = $npc['characterId'];
        $actorRef = ActorLink::identity($context, $characterId, $rid);
        if ($actorRef === null) {
            return new ApiResponse(409, ['status' => 'refused', 'reason' => 'ambiguous_actor']);
        }
        $label = $this->label(is_string($npc['name'] ?? null) ? $npc['name'] : '', $characterId);
        $counts = SceneReport::encodeCounts($scene['counts']);
        if ($counts === '') {
            return new ApiResponse(400, ['status' => 'refused', 'reason' => 'invalid_counts']);
        }

        $eventKey = strtolower($data['event_key']);
        $payload = [
            'text' => 'An Awww! scene was recorded.',
            'event_key' => $eventKey,
            'form_id' => $rid,
            'label' => $label,
            'end' => $scene['end'],
            'seconds' => $data['seconds'],
            'counts' => $counts,
        ];
        if ($isFf) {
            $payload['marker'] = $data['marker'];
        } else {
            $payload['actor_ref'] = $actorRef;
        }
        if ($scene['mood'] !== '') {
            $payload['mood'] = $scene['mood'];
        }

        return $this->writeInLoad($scope, function () use ($context, $scope, $characterId, $actorRef, $rid, $eventKey, $payload): ApiResponse {
            $membership = SaveMembership::read($context, $scope);
            if ($membership === null) {
                return new ApiResponse(409, ['status' => 'refused', 'reason' => 'save_witness_pending']);
            }
            if (ActorLink::identity($context, $characterId, $rid) !== $actorRef) {
                return new ApiResponse(409, ['status' => 'refused', 'reason' => 'ambiguous_actor']);
            }
            $store = $context->globalStore();
            $playthroughId = $scope['playthrough_id'];
            $indexKey = SceneReceipts::indexPrefix($playthroughId) . $eventKey;
            $indexedId = $store->get($indexKey);
            $legacy = $indexedId === null ? $context->saveStore()->get('recent_event_keys', []) : [];
            if (is_array($legacy) && isset($legacy[$eventKey])) {
                return new ApiResponse(409, ['status' => 'refused', 'reason' => 'receipt_outside_save']);
            }
            if (isset($membership[$eventKey])) {
                if (!is_int($indexedId) || $indexedId < 1 || !SceneReceipts::lockNative($playthroughId, $indexedId)) {
                    return new ApiResponse(409, ['status' => 'refused', 'reason' => 'receipt_unavailable']);
                }
                $previous = SceneReceipts::visible($context, $playthroughId, [$eventKey => true])[$indexedId] ?? null;
                if ($previous === null) {
                    return new ApiResponse(409, ['status' => 'refused', 'reason' => 'receipt_unavailable']);
                }
                if ($this->subjectId($previous['charactersPresent']) !== $characterId
                    || !$this->sameScene($previous['payload'], $payload)) {
                    return new ApiResponse(409, ['status' => 'refused', 'reason' => 'event_key_conflict']);
                }

                return new ApiResponse(200, ['status' => 'duplicate', 'event_id' => $indexedId]);
            }
            if ($indexedId !== null || SceneReceipts::hasNativeKey($playthroughId, $eventKey)) {
                return new ApiResponse(409, ['status' => 'refused', 'reason' => 'receipt_outside_save']);
            }

            $eventId = $context->core()->recordEvent(self::EVENT_NAME, [$characterId], ['subject'], $payload);
            if ($eventId < 1) {
                throw new \RuntimeException('CHIM returned no receipt ID');
            }
            $membership[$eventKey] = true;
            SaveMembership::write($context, $scope, $membership);
            // Reserve this key even if CHIM later rewinds or deletes the receipt.
            $store->set($indexKey, $eventId);

            return new ApiResponse(200, ['status' => 'recorded', 'event_id' => $eventId]);
        });
    }

    /** @param array{playthrough_id:string,session_id:string} $scope */
    private function writeInLoad(array $scope, \Closure $write): ApiResponse
    {
        $captured = Playthrough::captureTimelineSession();
        if (($captured['playthrough_id'] ?? null) !== $scope['playthrough_id']
            || ($captured['session_id'] ?? null) !== $scope['session_id']) {
            return new ApiResponse(409, ['status' => 'refused', 'reason' => 'changed_load']);
        }
        $lock = $this->receiptLock();
        if (!is_resource($lock)) {
            return new ApiResponse(409, ['status' => 'refused', 'reason' => 'receipt_busy']);
        }
        try {
            $outcome = Playthrough::withCurrentWorkerCapture($captured, $write);
            $result = $outcome['result'] ?? null;
            if (($outcome['outcome'] ?? null) === Playthrough::ACCEPTED && $result instanceof ApiResponse) {
                return $result;
            }

            return new ApiResponse(409, ['status' => 'refused', 'reason' => 'changed_load']);
        } catch (Throwable) {
            return new ApiResponse(500, ['status' => 'refused', 'reason' => 'receipt_write_failed']);
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private function sameScene(array $existing, array $expected): bool
    {
        foreach (['form_id', 'actor_ref', 'marker', 'end', 'seconds', 'counts', 'mood'] as $field) {
            if (($existing[$field] ?? null) !== ($expected[$field] ?? null)) {
                return false;
            }
        }

        return true;
    }

    private function proof(PluginContext $context, PluginRoute $route): ApiResponse
    {
        if (!$route->fromGame()) {
            return new ApiResponse(403, ['status' => 'refused', 'reason' => 'game_route_required']);
        }
        $scope = $this->currentGameScope($context, $route->game);
        if ($scope === null) {
            return new ApiResponse(409, ['status' => 'refused', 'reason' => 'changed_load']);
        }
        $data = $route->json();
        if ($data === null || !$this->hasExactKeys($data, ['form_id', 'challenge', 'marker'])
            || !is_int($data['form_id']) || !is_string($data['challenge']) || !is_string($data['marker'])) {
            return new ApiResponse(400, ['status' => 'refused', 'reason' => 'invalid_body']);
        }
        $data['challenge'] = strtolower($data['challenge']);
        $data['marker'] = strtolower($data['marker']);
        if (preg_match('/\A[0-9a-f]{32}\z/', $data['challenge']) !== 1
            || preg_match('/\A[0-9a-f]{32}\z/', $data['marker']) !== 1 || $data['marker'] === str_repeat('0', 32)) {
            return new ApiResponse(400, ['status' => 'refused', 'reason' => 'invalid_proof']);
        }
        $rid = $this->runtimeId($data['form_id']);
        if ($rid === null || !str_starts_with($rid, 'FF')) {
            return new ApiResponse(400, ['status' => 'refused', 'reason' => 'invalid_reference']);
        }
        $npc = $context->core()->npcs()->byRid($rid);
        if ($npc === null || !is_int($npc['characterId'] ?? null) || !ActorLink::matches($context, $npc['characterId'], $rid, true)) {
            return new ApiResponse(409, ['status' => 'refused', 'reason' => 'actor_link_changed']);
        }
        $proof = new FfProof();
        if (!$proof->complete($data['challenge'], $route->game, $rid, $npc['characterId'], $data['marker'], $scope['playthrough_id'], $scope['session_id'])) {
            return new ApiResponse(409, ['status' => 'refused', 'reason' => 'proof_not_current']);
        }

        return new ApiResponse(200, ['status' => 'proven']);
    }

    private function journal(PluginContext $context, PluginRoute $route): ApiResponse
    {
        if (!$route->fromGame()) {
            return new ApiResponse(403, ['status' => 'refused', 'reason' => 'game_route_required']);
        }
        $characterId = null;
        if (array_key_exists('characterId', $route->query)) {
            $queryId = $route->query['characterId'];
            if (!is_string($queryId) || preg_match('/\A[1-9][0-9]{0,9}\z/', $queryId) !== 1
                || filter_var($queryId, FILTER_VALIDATE_INT) === false) {
                return new ApiResponse(400, ['status' => 'refused', 'reason' => 'invalid_character_id']);
            }
            $characterId = (int) $queryId;
        }
        $scope = $this->currentGameScope($context, $route->game);
        if ($scope === null) {
            return new ApiResponse(409, ['status' => 'refused', 'reason' => 'changed_load']);
        }

        if (SaveMembership::read($context, $scope) === null) {
            return new ApiResponse(409, ['status' => 'refused', 'reason' => 'save_witness_pending']);
        }

        return new ApiResponse(200, (new DepartmentOverview($context))->gameOverview(
            $characterId,
            $scope['playthrough_id'],
            $scope['session_id']
        ));
    }

    /** @return list<string> */
    private function remember(PluginContext $context, TurnBinding $binding, ContextSectionsPayload $payload): array
    {
        $deadline = hrtime(true) + self::PROMPT_BUDGET_NS;
        if ($context->setting('recall_in_prompts') !== true || $payload->npcCharacterId === null
            || $payload->speakerCharacterId !== null || $payload->turnKind() !== TurnKind::PLAYER) {
            return [];
        }
        $active = $context->core()->playthrough();
        $activeGame = GameBridge::session();
        $rid = $binding->current($payload, $activeGame);
        $characterId = $payload->npcCharacterId;
        $actorRef = $active !== null && is_string($rid) ? ActorLink::identity($context, $characterId, $rid) : null;
        if ($active === null || $activeGame === null || $active['id'] !== $payload->playthroughId || $rid === null
            || $actorRef === null) {
            return [];
        }
        $isFf = str_starts_with($rid, 'FF');
        $membership = SaveMembership::read($context, $activeGame);
        if ($membership === null) {
            return [];
        }
        $events = SceneReceipts::visible($context, $active['id'], $membership);
        $summaries = $this->summaries($events, $active['id'], $characterId, $rid, $isFf, null, $actorRef);
        if ($summaries === []) {
            return [];
        }
        if (!$isFf) {
            if (ActorLink::identity($context, $characterId, $rid) !== $actorRef || !$this->scopeStillCurrent($context, $activeGame)) {
                return [];
            }
            $line = SceneReport::reminder($summaries);

            return $line === null ? [] : [$line];
        }

        $sessionId = is_string($activeGame['session_id'] ?? null) ? $activeGame['session_id'] : '';
        $proof = new FfProof();
        $challenge = $proof->begin($active['id'], $sessionId, $rid, $characterId);
        if ($challenge === null) {
            return [];
        }
        try {
            $signedFormId = $this->signedRuntimeId($rid);
            if ($signedFormId === null || !BoundedProofPush::send(['form_id' => $signedFormId, 'challenge' => $challenge], $deadline)) {
                return [];
            }
            $marker = null;
            while (hrtime(true) < $deadline) {
                $marker = $proof->take($challenge, $active['id'], $sessionId, $rid, $characterId);
                if ($marker !== null) {
                    break;
                }
                usleep(1000);
            }
            if ($marker === null || hrtime(true) >= $deadline || !$this->scopeStillCurrent($context, $activeGame)) {
                return [];
            }
            $currentMembership = SaveMembership::read($context, $activeGame);
            $currentEvents = $currentMembership === null ? [] : SceneReceipts::visible($context, $active['id'], $currentMembership);
            $verified = $this->summaries(
                array_intersect_key($currentEvents, $events), $active['id'], $characterId, $rid, true, $marker, $actorRef
            );
            if (ActorLink::identity($context, $characterId, $rid) !== $actorRef
                || !$this->scopeStillCurrent($context, $activeGame) || hrtime(true) >= $deadline) {
                return [];
            }
            $line = SceneReport::reminder($verified);

            return $line === null ? [] : [$line];
        } finally {
            $proof->cancel($challenge);
        }
    }

    /** @return list<string> */
    private function summaries(array $events, string $playthroughId, int $characterId, string $rid, bool $isFf, ?string $marker, string $actorRef): array
    {
        $summaries = [];
        foreach ($events as $event) {
            if (($event['playthroughId'] ?? null) !== $playthroughId || $this->subjectId($event['charactersPresent'] ?? null) !== $characterId) {
                continue;
            }
            $payload = $event['payload'] ?? null;
            if (!is_array($payload) || ($payload['form_id'] ?? null) !== $rid) {
                continue;
            }
            $storedMarker = $payload['marker'] ?? '';
            $storedActorRef = $payload['actor_ref'] ?? null;
            if ($isFf) {
                if (!is_string($storedMarker) || preg_match('/\A[0-9a-f]{32}\z/', $storedMarker) !== 1
                    || $storedMarker === str_repeat('0', 32) || ($marker !== null && $storedMarker !== $marker)
                    || ($storedActorRef !== null && $storedActorRef !== $actorRef)) {
                    continue;
                }
            } elseif ($storedMarker !== '' || $storedActorRef !== $actorRef) {
                continue;
            }
            $counts = is_string($payload['counts'] ?? null) ? SceneReport::decodeCounts($payload['counts']) : null;
            if ($counts === null || !is_string($payload['end'] ?? null) || !is_int($payload['seconds'] ?? null)) {
                continue;
            }
            $summary = SceneReport::summary([
                'end' => $payload['end'],
                'mood' => is_string($payload['mood'] ?? null) ? $payload['mood'] : '',
                'counts' => $counts,
            ], $payload['seconds']);
            if ($summary !== null) {
                $summaries[] = $summary;
                if (count($summaries) >= 3) {
                    break;
                }
            }
        }

        return $summaries;
    }

    private function currentGameScope(PluginContext $context, ?array $routeGame): ?array
    {
        if (!is_array($routeGame) || !is_string($routeGame['playthrough_id'] ?? null) || $routeGame['playthrough_id'] === ''
            || !is_string($routeGame['session_id'] ?? null) || $routeGame['session_id'] === '') {
            return null;
        }
        $active = $context->core()->playthrough();
        $game = GameBridge::session();
        if ($active === null || $active['id'] !== $routeGame['playthrough_id']
            || ($game['playthrough_id'] ?? null) !== $routeGame['playthrough_id']
            || ($game['session_id'] ?? null) !== $routeGame['session_id']) {
            return null;
        }

        return ['playthrough_id' => $routeGame['playthrough_id'], 'session_id' => $routeGame['session_id']];
    }

    private function scopeStillCurrent(PluginContext $context, ?array $scope): bool
    {
        if (!is_array($scope) || !is_string($scope['playthrough_id'] ?? null) || !is_string($scope['session_id'] ?? null)) {
            return false;
        }
        $active = $context->core()->playthrough();
        $game = GameBridge::session();

        return $active !== null && $active['id'] === $scope['playthrough_id']
            && ($game['playthrough_id'] ?? null) === $scope['playthrough_id']
            && ($game['session_id'] ?? null) === $scope['session_id'];
    }

    private function subjectId(mixed $participants): ?int
    {
        if (!is_array($participants)) {
            return null;
        }
        $subjects = [];
        foreach ($participants as $participant) {
            if (!is_array($participant) || ($participant['role'] ?? null) !== 'subject') {
                continue;
            }
            $subjects[] = $participant['character_id'] ?? $participant['characterId'] ?? null;
        }

        return count($subjects) === 1 && is_int($subjects[0]) && $subjects[0] > 0 ? $subjects[0] : null;
    }

    private function runtimeId(int $formId): ?string
    {
        if ($formId < -2147483648 || $formId > 2147483647) {
            return null;
        }
        $rid = sprintf('%08X', $formId & 0xffffffff);

        return $rid === '00000000' ? null : $rid;
    }

    private function signedRuntimeId(string $rid): ?int
    {
        if (preg_match('/\AFF[0-9A-F]{6}\z/', $rid) !== 1) {
            return null;
        }
        $value = hexdec($rid);

        return is_int($value) ? $value - 4294967296 : -1;
    }

    private function label(string $name, int $characterId): string
    {
        $name = trim($name);
        if ($name === '' || strlen($name) > 240 || preg_match('/\p{Cc}/u', $name) === 1) {
            return 'NPC ' . $characterId;
        }

        return mb_substr($name, 0, 80, 'UTF-8');
    }

    /** @param array<string, mixed> $data @param list<string> $keys */
    private function hasExactKeys(array $data, array $keys): bool
    {
        $actual = array_keys($data);
        sort($actual);
        sort($keys);

        return $actual === $keys;
    }

    private function receiptLock()
    {
        $path = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'chim-awww-bridge-intake.lock';
        $handle = @fopen($path, 'c+b');
        if (!is_resource($handle) || !@chmod($path, 0600)) {
            if (is_resource($handle)) {
                fclose($handle);
            }

            return null;
        }
        if (!flock($handle, LOCK_EX | LOCK_NB)) {
            fclose($handle);

            return null;
        }

        return $handle;
    }
}
