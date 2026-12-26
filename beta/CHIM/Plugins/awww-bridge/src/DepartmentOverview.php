<?php
declare(strict_types=1);

namespace AwwwBridge;

use Chim\Managers\PluginManager\Api\PluginContext;
use Chim\Managers\PluginManager\GameBridge;

/** Read-only bounded journal DTO for Awww pages and the optional Department service. */
final class DepartmentOverview
{
    public function __construct(private readonly PluginContext $context)
    {
    }

    /** @return array{version:int,title:string,summary:string,items:list<array{title:string,detail:string,characterId?:int,gamets?:int}>} */
    public function overview(array $scope): array
    {
        if (count($scope) !== 3 || !array_key_exists('playthroughId', $scope)
            || !array_key_exists('sessionId', $scope) || !array_key_exists('characterId', $scope)) {
            return $this->empty(null);
        }
        $playthroughId = $scope['playthroughId'] ?? null;
        $sessionId = $scope['sessionId'] ?? null;
        $characterId = $scope['characterId'] ?? null;
        if (!is_string($playthroughId) || $playthroughId === '' || strlen($playthroughId) > 80
            || !is_string($sessionId) || $sessionId === '' || strlen($sessionId) > 80
            || ($characterId !== null && (!is_int($characterId) || $characterId < 1))) {
            return $this->empty(is_int($characterId) && $characterId > 0 ? $characterId : null);
        }
        $active = $this->context->core()->playthrough();
        $game = GameBridge::session();
        if ($active === null || $active['id'] !== $playthroughId
            || ($game['playthrough_id'] ?? null) !== $playthroughId || ($game['session_id'] ?? null) !== $sessionId) {
            return $this->empty($characterId);
        }

        $overview = $characterId === null
            ? $this->aggregate($playthroughId)
            : $this->build($characterId, $playthroughId);
        $after = $this->context->core()->playthrough();
        $afterGame = GameBridge::session();

        return $after !== null && $after['id'] === $playthroughId
            && ($afterGame['playthrough_id'] ?? null) === $playthroughId && ($afterGame['session_id'] ?? null) === $sessionId
            ? $overview : $this->empty($characterId);
    }

    /** @return array{version:int,title:string,summary:string,items:list<array{title:string,detail:string,characterId?:int,gamets?:int}>} */
    public function webOverview(?int $characterId): array
    {
        if ($characterId !== null && $characterId < 1) {
            return $this->empty(null);
        }
        $active = $this->context->core()->playthrough();
        if ($active === null) {
            return $this->empty($characterId);
        }
        $overview = $this->build($characterId, $active['id']);

        return ($this->context->core()->playthrough()['id'] ?? null) === $active['id'] ? $overview : $this->empty($characterId);
    }

    /** Keeps the exact game route scope across the actor-filtered read. */
    public function gameOverview(?int $characterId, string $playthroughId, string $sessionId): array
    {
        if (($characterId !== null && $characterId < 1) || !$this->scopeIsCurrent($playthroughId, $sessionId)) {
            return $this->empty($characterId !== null && $characterId > 0 ? $characterId : null);
        }
        $overview = $this->build($characterId, $playthroughId);

        return $this->scopeIsCurrent($playthroughId, $sessionId) ? $overview : $this->empty($characterId);
    }

    private function aggregate(string $playthroughId): array
    {
        $count = 0;
        foreach ($this->context->core()->events()->recent([AwwwBridgePlugin::EVENT_TYPE], 100) as $event) {
            if (($event['playthroughId'] ?? null) === $playthroughId
                && $this->subjectId($event['charactersPresent'] ?? null) !== null
                && $this->receipt($event['payload'] ?? null) !== null) {
                $count++;
            }
        }

        return [
            'version' => 1,
            'title' => 'Awww! Journal',
            'summary' => $count === 1
                ? '1 recent Awww! scene receipt is in this playthrough.'
                : $count . ' recent Awww! scene receipts are in this playthrough.',
            'items' => [],
        ];
    }

    private function scopeIsCurrent(string $playthroughId, string $sessionId): bool
    {
        $active = $this->context->core()->playthrough();
        $game = GameBridge::session();

        return $active !== null && ($active['id'] ?? null) === $playthroughId
            && ($game['playthrough_id'] ?? null) === $playthroughId
            && ($game['session_id'] ?? null) === $sessionId;
    }

    private function build(?int $characterId, string $playthroughId): array
    {
        $events = $this->context->core()->events()->recent([AwwwBridgePlugin::EVENT_TYPE], 100, $characterId);
        $items = [];
        foreach ($events as $event) {
            if (($event['playthroughId'] ?? null) !== $playthroughId) {
                continue;
            }
            $id = $this->subjectId($event['charactersPresent'] ?? null);
            if ($id === null || ($characterId !== null && $id !== $characterId)) {
                continue;
            }
            $receipt = $this->receipt($event['payload'] ?? null);
            if ($receipt === null) {
                continue;
            }
            $isFf = str_starts_with($receipt['formId'], 'FF');
            $actorRef = ActorLink::identity($this->context, $id, $receipt['formId']);
            $actorMatches = !$isFf && $actorRef !== null && $receipt['actorRef'] === $actorRef;
            if ($characterId !== null && !$actorMatches) {
                continue;
            }

            $label = $this->label($receipt['label']);
            $title = $isFf ? $receipt['formId'] . ' · ' . $label : $label;
            $item = ['title' => 'Awww! ' . $title, 'detail' => $receipt['summary']];
            if ($actorMatches) {
                $item['characterId'] = $id;
            }
            if (is_int($event['gamets'] ?? null)) {
                $item['gamets'] = $event['gamets'];
            }
            $items[] = $item;
            if (count($items) >= 12) {
                break;
            }
        }

        return [
            'version' => 1,
            'title' => 'Awww! Journal',
            'summary' => $items === []
                ? ($characterId === null ? 'No Awww! scenes are recorded in this playthrough.' : 'No verified stable-reference Awww! scenes are recorded for this actor.')
                : ($characterId === null ? 'Recent Awww! scenes. FF references keep their captured runtime IDs.' : 'Recent Awww! scenes for this stable actor.'),
            'items' => $items,
        ];
    }

    /** @return array{formId:string,label:string,summary:string,actorRef:?string}|null */
    private function receipt(mixed $payload): ?array
    {
        if (!is_array($payload) || !is_string($payload['form_id'] ?? null)
            || preg_match('/\A[0-9A-F]{8}\z/', $payload['form_id']) !== 1
            || !is_string($payload['label'] ?? null) || !is_string($payload['end'] ?? null)
            || !is_int($payload['seconds'] ?? null) || !is_string($payload['counts'] ?? null)) {
            return null;
        }
        $actorRef = $payload['actor_ref'] ?? null;
        if (array_key_exists('actor_ref', $payload) && (!is_string($actorRef) || $actorRef === '' || strlen($actorRef) > 240
            || preg_match('/[\x00-\x1F\x7F]/', $actorRef) === 1)) {
            return null;
        }
        $counts = SceneReport::decodeCounts($payload['counts']);
        if ($counts === null) {
            return null;
        }
        $marker = $payload['marker'] ?? '';
        if (str_starts_with($payload['form_id'], 'FF')) {
            if (!is_string($marker) || preg_match('/\A[0-9a-f]{32}\z/', $marker) !== 1 || $marker === str_repeat('0', 32)) {
                return null;
            }
            if ($actorRef !== null && $actorRef !== $payload['form_id']) {
                return null;
            }
        } elseif ($marker !== '') {
            return null;
        }
        $mood = is_string($payload['mood'] ?? null) ? strtolower($payload['mood']) : '';
        $summary = SceneReport::summary(['end' => $payload['end'], 'mood' => $mood, 'counts' => $counts], $payload['seconds']);
        if ($summary === null) {
            return null;
        }

        return ['formId' => $payload['form_id'], 'label' => $payload['label'], 'summary' => $summary, 'actorRef' => $actorRef];
    }

    private function subjectId(mixed $participants): ?int
    {
        if (!is_array($participants)) {
            return null;
        }
        $subjects = [];
        foreach ($participants as $participant) {
            if (is_array($participant) && ($participant['role'] ?? null) === 'subject') {
                $subjects[] = $participant['character_id'] ?? $participant['characterId'] ?? null;
            }
        }

        return count($subjects) === 1 && is_int($subjects[0]) && $subjects[0] > 0 ? $subjects[0] : null;
    }

    private function label(string $label): string
    {
        $label = trim($label);
        if ($label === '' || strlen($label) > 240 || preg_match('/\p{Cc}/u', $label) === 1) {
            return 'actor';
        }

        return mb_substr($label, 0, 80, 'UTF-8');
    }

    private function empty(?int $characterId): array
    {
        return [
            'version' => 1,
            'title' => 'Awww! Journal',
            'summary' => $characterId === null ? 'No active playthrough is available.' : 'No current actor history is available.',
            'items' => [],
        ];
    }
}
