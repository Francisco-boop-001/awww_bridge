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
    private const MAX_SAVED_KEYS = 256;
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
        $registrar->route('POST', 'touch', fn (PluginRoute $route): ApiResponse => $this->touch($context, $route));
        $registrar->route('POST', 'proof', fn (PluginRoute $route): ApiResponse => $this->proof($context, $route));
        $registrar->route('GET', 'journal', fn (PluginRoute $route): ApiResponse => $this->journal($context, $route));
        $registrar->service('department', new DepartmentOverview($context));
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
            || preg_match('/\A[0-9a-f]{32}\z/', $data['event_key']) !== 1
            || !is_string($data['marker'])) {
            return new ApiResponse(400, ['status' => 'refused', 'reason' => 'invalid_body']);
        }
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
            $payload = [
                'text' => 'An Awww! scene was recorded.',
                'event_key' => $data['event_key'],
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
            $outcome = Playthrough::withCurrentWorkerCapture($captured, function () use (
                $context,
                $scope,
                $characterId,
                $actorRef,
                $rid,
                $isFf,
                $data,
                $payload
            ): array {
                $game = GameBridge::session();
                if (($game['playthrough_id'] ?? null) !== $scope['playthrough_id']
                    || ($game['session_id'] ?? null) !== $scope['session_id']
                    || ActorLink::identity($context, $characterId, $rid) !== $actorRef) {
                    return ['status' => 'refused', 'reason' => 'changed_load'];
                }
                $storedKeys = $context->saveStore()->get('recent_event_keys', []);
                $keys = $this->cleanKeyMap(is_array($storedKeys) ? $storedKeys : []);
                $expectedMarker = $isFf ? $data['marker'] : '';
                $known = $keys[$data['event_key']] ?? null;
                if (is_array($known)) {
                    if (($known['characterId'] ?? null) !== $characterId || ($known['formId'] ?? null) !== $rid
                        || ($known['marker'] ?? '') !== $expectedMarker || ($known['actorRef'] ?? null) !== $actorRef
                        || !is_int($known['eventId'] ?? null) || $known['eventId'] < 1) {
                        return ['status' => 'refused', 'reason' => 'event_key_conflict'];
                    }

                    return ['status' => 'duplicate', 'event_id' => $known['eventId']];
                }
                foreach ($context->core()->events()->recent([self::EVENT_TYPE], 100) as $event) {
                    $eventPayload = is_array($event['payload'] ?? null) ? $event['payload'] : [];
                    if (($eventPayload['event_key'] ?? null) !== $data['event_key']) {
                        continue;
                    }
                    $eventActorRef = $eventPayload['actor_ref'] ?? (str_starts_with($rid, 'FF') ? ($eventPayload['form_id'] ?? null) : null);
                    if ($this->subjectId($event['charactersPresent'] ?? null) !== $characterId
                        || ($eventPayload['form_id'] ?? null) !== $rid || $eventActorRef !== $actorRef
                        || ($eventPayload['marker'] ?? '') !== $expectedMarker
                        || !is_int($event['eventId'] ?? null) || $event['eventId'] < 1) {
                        return ['status' => 'refused', 'reason' => 'event_key_conflict'];
                    }

                    return ['status' => 'duplicate', 'event_id' => $event['eventId']];
                }
                if (($game = GameBridge::session()) === null || ($game['playthrough_id'] ?? null) !== $scope['playthrough_id']
                    || ($game['session_id'] ?? null) !== $scope['session_id']
                    || ActorLink::identity($context, $characterId, $rid) !== $actorRef) {
                    return ['status' => 'refused', 'reason' => 'changed_load'];
                }

                $eventId = $context->core()->recordEvent(self::EVENT_NAME, [$characterId], ['subject'], $payload);
                if ($eventId < 1) {
                    return ['status' => 'refused', 'reason' => 'receipt_write_failed'];
                }
                $keys[$data['event_key']] = [
                    'eventId' => $eventId,
                    'characterId' => $characterId,
                    'formId' => $rid,
                    'marker' => $expectedMarker,
                    'actorRef' => $actorRef,
                ];
                while (count($keys) > self::MAX_SAVED_KEYS) {
                    array_shift($keys);
                }
                $context->saveStore()->set('recent_event_keys', $keys);

                return ['status' => 'recorded', 'event_id' => $eventId];
            });
            if (($outcome['outcome'] ?? null) !== Playthrough::ACCEPTED || !is_array($outcome['result'] ?? null)) {
                return new ApiResponse(409, ['status' => 'refused', 'reason' => 'changed_load']);
            }
            $result = $outcome['result'];
            if (in_array($result['status'] ?? null, ['recorded', 'duplicate'], true) && is_int($result['event_id'] ?? null) && $result['event_id'] > 0) {
                return new ApiResponse(200, ['status' => $result['status'], 'event_id' => $result['event_id']]);
            }
            if (($result['reason'] ?? null) === 'event_key_conflict') {
                return new ApiResponse(409, ['status' => 'refused', 'reason' => 'event_key_conflict']);
            }
            if (($result['reason'] ?? null) === 'changed_load') {
                return new ApiResponse(409, ['status' => 'refused', 'reason' => 'changed_load']);
            }

            return new ApiResponse(500, ['status' => 'refused', 'reason' => 'receipt_write_failed']);
        } catch (Throwable) {
            return new ApiResponse(500, ['status' => 'refused', 'reason' => 'receipt_write_failed']);
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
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
        if ($active === null || $active['id'] !== $payload->playthroughId || $rid === null
            || $actorRef === null) {
            return [];
        }
        $isFf = str_starts_with($rid, 'FF');
        $events = $context->core()->events()->recent([self::EVENT_TYPE], 100, $characterId);
        $summaries = $this->summaries($events, $active['id'], $characterId, $rid, $isFf, null, $actorRef);
        if ($summaries === []) {
            return [];
        }
        if (!$isFf) {
            if (!$this->scopeStillCurrent($context, $activeGame) || !$this->eventsStillCurrent($context, $events, $active['id'])
                || ActorLink::identity($context, $characterId, $rid) !== $actorRef) {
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
            if ($marker === null || !$this->scopeStillCurrent($context, $activeGame)
                || ActorLink::identity($context, $characterId, $rid) !== $actorRef
                || !$this->eventsStillCurrent($context, $events, $active['id'])) {
                return [];
            }
            $verified = $this->summaries($events, $active['id'], $characterId, $rid, true, $marker, $actorRef);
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

    private function eventsStillCurrent(PluginContext $context, array $events, string $playthroughId): bool
    {
        foreach ($events as $event) {
            if (($event['playthroughId'] ?? null) !== $playthroughId) {
                return false;
            }
        }

        return ($context->core()->playthrough()['id'] ?? null) === $playthroughId;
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
            $id = $participant['character_id'] ?? $participant['characterId'] ?? null;
            if (is_int($id) && $id > 0) {
                $subjects[] = $id;
            }
        }

        return count($subjects) === 1 ? $subjects[0] : null;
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

    /** @param array<mixed> $keys @return array<string, array{eventId:int,characterId:int,formId:string,marker:string,actorRef:string}> */
    private function cleanKeyMap(array $keys): array
    {
        $clean = [];
        foreach ($keys as $key => $entry) {
            if (!is_string($key) || preg_match('/\A[0-9a-f]{32}\z/', $key) !== 1
                || !is_array($entry) || !is_int($entry['eventId'] ?? null) || $entry['eventId'] < 1
                || !is_int($entry['characterId'] ?? null) || $entry['characterId'] < 1
                || !is_string($entry['formId'] ?? null) || preg_match('/\A[0-9A-F]{8}\z/', $entry['formId']) !== 1
                || !is_string($entry['actorRef'] ?? null) || $entry['actorRef'] === '' || strlen($entry['actorRef']) > 240
                || preg_match('/[\x00-\x1F\x7F]/', $entry['actorRef']) === 1) {
                continue;
            }
            $marker = $entry['marker'] ?? '';
            $isFf = str_starts_with($entry['formId'], 'FF');
            if (!is_string($marker) || ($isFf
                    ? preg_match('/\A[0-9a-f]{32}\z/', $marker) !== 1 || $marker === str_repeat('0', 32)
                    : $marker !== '') || ($isFf && $entry['actorRef'] !== $entry['formId'])) {
                continue;
            }
            $clean[$key] = [
                'eventId' => $entry['eventId'],
                'characterId' => $entry['characterId'],
                'formId' => $entry['formId'],
                'marker' => $marker,
                'actorRef' => $entry['actorRef'],
            ];
        }
        uasort($clean, static fn (array $left, array $right): int => $left['eventId'] <=> $right['eventId']);

        return array_slice($clean, -self::MAX_SAVED_KEYS, null, true);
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
