<?php

/**
 * Awww! to CHIM: the CHIM server half of the Awww! bridge.
 *
 * The game half (Scripts/Source/AwwwBridgeChim.psc) sends plugin.awww-bridge.scene_ended when an Awww! scene
 * ends. Before the event is stored, this class writes its history line with the CHIM (Legacy) bridge's own wording
 * (lib/sentence.php), or drops a scene that has nothing to tell. After it is stored, the touched NPC's memory goes
 * into npcData(), which follows saves. Every NPC prompt then gets the same short memory line as before.
 */
declare(strict_types=1);

namespace AwwwBridge;

use Chim\Lib\Logger;
use Chim\Managers\PluginManager\Api\Hooks;
use Chim\Managers\PluginManager\Api\Payload\ApiResponse;
use Chim\Managers\PluginManager\Api\Payload\ContextSectionsPayload;
use Chim\Managers\PluginManager\Api\Payload\GameEventPayload;
use Chim\Managers\PluginManager\Api\Payload\GameEventRecordedEvent;
use Chim\Managers\PluginManager\Api\PluginContext;
use Chim\Managers\PluginManager\Api\PluginInterface;
use Chim\Managers\PluginManager\Api\PluginRegistrar;
use Chim\Managers\PluginManager\Api\PluginRoute;

require_once __DIR__ . '/../lib/sentence.php';

final class AwwwBridgePlugin implements PluginInterface
{
    public const SCENE_EVENT = 'plugin.awww-bridge.scene_ended';
    private const COUNT_KEYS = [
        'gentle', 'rough', 'kisses', 'french', 'pecks', 'pokes',
        'pinches', 'boops', 'flicks', 'chin', 'lap', 'asleep',
    ];
    private const SEVEN_GAME_DAYS = 70000000;
    // The global store key that lists the NPCs with Awww! memory, for the page.
    private const TOUCHED_KEY = 'touched';
    private const MAX_TOUCHED = 2000;

    public function register(PluginRegistrar $registrar): void
    {
        $context = $registrar->context();

        $registrar->filter(Hooks::GAME_EVENT_RECEIVED, fn (GameEventPayload $event) => $this->writeHistoryLine($context, $event));
        $registrar->on(Hooks::GAME_EVENT_RECORDED, fn (GameEventRecordedEvent $event) => $this->remember($context, $event));
        $registrar->promptSection('awww_memory', fn (ContextSectionsPayload $turn) => $this->promptLines($context, $turn));
        $registrar->route('GET', 'memory', fn (PluginRoute $route) => new ApiResponse(200, ['memory' => self::remembered($context)]));
        $registrar->route('DELETE', 'memory', fn (PluginRoute $route) => new ApiResponse(200, ['cleared' => self::forget($context, null)]));
        $registrar->route('DELETE', 'memory/{characterId}', fn (PluginRoute $route) =>
            new ApiResponse(200, ['cleared' => self::forget($context, (int) $route->parameters['characterId'])]));
    }

    /**
     * Parses the Awww! summary line, as the CHIM (Legacy) bridge did, or returns null for anything else.
     *
     * @return array{end: string, mood: string, seconds: int, counts: array<string, int>}|null
     */
    public static function parseScene(mixed $raw, mixed $seconds): ?array
    {
        if (!is_string($raw) || strlen($raw) > 400 || !mb_check_encoding($raw, 'UTF-8') ||
            !is_int($seconds) || $seconds < 0 || $seconds > 3600) {
            return null;
        }
        $pattern = '~\Av=1;end=(?<end>left|enough|fight|cut);mood=(?<mood>[^;="\\\\|\x00-\x1f]{0,120});rel=[^;="\\\\|\x00-\x1f]{0,120}';
        foreach (self::COUNT_KEYS as $key) {
            $pattern .= ";{$key}=(?<{$key}>[0-9]{1,4})";
        }
        if (preg_match($pattern . '\z~D', $raw, $match) !== 1) {
            return null;
        }
        $counts = [];
        foreach (self::COUNT_KEYS as $key) {
            $counts[$key] = (int) $match[$key];
        }

        return ['end' => $match['end'], 'mood' => $match['mood'], 'seconds' => $seconds, 'counts' => $counts];
    }

    /**
     * Writes the scene's history line before chim stores it, or drops a scene with nothing to tell.
     */
    private function writeHistoryLine(PluginContext $context, GameEventPayload $event): GameEventPayload
    {
        if (($event->event['event_type'] ?? null) !== self::SCENE_EVENT) {
            return $event;
        }
        $payload = is_array($event->event['payload'] ?? null) ? $event->event['payload'] : [];
        $scene = self::parseScene($payload['raw'] ?? null, $payload['seconds'] ?? null);
        if ($scene === null || $context->setting('record_scenes') !== true) {
            return $event->drop();
        }
        $name = $this->touchedName($context, $event->event, $payload);
        $player = (string) ($context->core()->player()->summary()['name'] ?? '');
        if ($name === null || $player === '') {
            return $event->drop();
        }
        $sentence = \awwwBuildSentence($scene, $name, $player, $context->setting('mention_kisses') === true);
        if ($sentence['kind'] === 'nothing') {
            return $event->drop();
        }
        $payload['text'] = $sentence['text'];

        return $event->withEvent(['payload' => $payload] + $event->event);
    }

    /**
     * Returns the CHIM name of the touched NPC, or the name the game sent when CHIM does not know the NPC yet.
     *
     * @param array<string, mixed> $event
     * @param array<string, mixed> $payload
     */
    private function touchedName(PluginContext $context, array $event, array $payload): ?string
    {
        foreach (is_array($event['characters_present'] ?? null) ? $event['characters_present'] : [] as $character) {
            if (is_array($character) && ($character['role'] ?? null) === 'touched' && is_string($character['rid'] ?? null)) {
                $npc = $context->core()->npcs()->byRid($character['rid']);
                if ($npc !== null) {
                    return $npc['name'];
                }
            }
        }
        $name = $payload['npc_name'] ?? null;

        return is_string($name) && trim($name) !== '' && mb_strlen($name) <= 80 ? trim($name) : null;
    }

    /**
     * Adds one stored scene to the touched NPC's memory. Runs in the plugin-events worker, at least once per event.
     */
    private function remember(PluginContext $context, GameEventRecordedEvent $event): void
    {
        if ($event->eventType !== self::SCENE_EVENT) {
            return;
        }
        $scene = self::parseScene($event->payload['raw'] ?? null, $event->payload['seconds'] ?? null);
        $characterId = null;
        foreach ($event->charactersPresent as $character) {
            if (($character['role'] ?? null) === 'touched' && is_int($character['character_id'] ?? null)) {
                $characterId = $character['character_id'];
            }
        }
        if ($scene === null || $characterId === null) {
            return;
        }
        $data = $context->npcData($characterId);
        $memory = self::memory($data);
        // npcData() already rewinds with a loaded save. A repeat or late delivery of an event older than the
        // memory is skipped instead of starting a new count.
        if ($memory !== null && ($memory['last_event_id'] === $event->eventId || $memory['last_gamets'] > $event->gamets)) {
            return;
        }
        $memory ??= ['scenes' => 0];
        $data['memory'] = [
            'scenes' => $memory['scenes'] < PHP_INT_MAX ? $memory['scenes'] + 1 : PHP_INT_MAX,
            'last_end' => $scene['end'],
            'last_mood' => \awwwMoodKey($scene['mood']),
            'last_gamets' => $event->gamets,
            'last_real' => time(),
            'last_event_id' => $event->eventId,
        ];
        if (!$context->setNpcData($characterId, $data)) {
            $context->log(Logger::WARN, "memory_write_failed character_id={$characterId} event_id={$event->eventId}");
            return;
        }
        $touched = $context->globalStore()->get(self::TOUCHED_KEY, []);
        $touched = is_array($touched) ? $touched : [];
        if (!in_array($characterId, $touched, true)) {
            $touched[] = $characterId;
            $context->globalStore()->set(self::TOUCHED_KEY, array_slice($touched, -self::MAX_TOUCHED));
        }
    }

    /**
     * Returns the memory line for the answering NPC: recent scenes, but not in the ten minutes after one,
     * while the history line is still in view.
     *
     * @return list<string>
     */
    private function promptLines(PluginContext $context, ContextSectionsPayload $turn): array
    {
        if ($turn->npcCharacterId === null || $context->setting('record_scenes') !== true) {
            return [];
        }
        $memory = self::memory($context->npcData($turn->npcCharacterId));
        if ($memory === null) {
            return [];
        }
        $recentEnough = $turn->gamets >= $memory['last_gamets'] && $turn->gamets - $memory['last_gamets'] <= self::SEVEN_GAME_DAYS &&
            time() - $memory['last_real'] > 600;
        $player = (string) ($context->core()->player()->summary()['name'] ?? '');
        $line = $player === '' ? '' : \awwwPromptLine($memory, $player, $recentEnough);

        return $line === '' ? [] : [$line];
    }

    /**
     * Returns the checked Awww! memory from an NPC's plugin data, or null when there is none or it is malformed.
     *
     * @param array<string, mixed> $data
     * @return array{scenes: int, last_end: string, last_mood: string, last_gamets: int, last_real: int, last_event_id: int}|null
     */
    private static function memory(array $data): ?array
    {
        $memory = $data['memory'] ?? null;
        if (!is_array($memory) || !is_int($memory['scenes'] ?? null) || $memory['scenes'] < 1 ||
            !in_array($memory['last_end'] ?? null, ['left', 'enough', 'fight'], true) ||
            !is_string($memory['last_mood'] ?? null) || $memory['last_mood'] !== \awwwMoodKey($memory['last_mood']) ||
            !is_int($memory['last_gamets'] ?? null) || !is_int($memory['last_real'] ?? null) ||
            !is_int($memory['last_event_id'] ?? null)) {
            return null;
        }

        return $memory;
    }

    /**
     * Lists the NPCs with Awww! memory in the loaded save, for the page and the memory route.
     *
     * @return list<array{characterId: int, name: string, scenes: int, last_end: string, last_mood: string}>
     */
    public static function remembered(PluginContext $context): array
    {
        $rows = [];
        $touched = $context->globalStore()->get(self::TOUCHED_KEY, []);
        foreach (is_array($touched) ? $touched : [] as $characterId) {
            $memory = is_int($characterId) ? self::memory($context->npcData($characterId)) : null;
            $npc = $memory === null ? null : $context->core()->npcs()->get($characterId);
            if ($npc !== null) {
                $rows[] = ['characterId' => $characterId, 'name' => $npc['name'], 'scenes' => $memory['scenes'],
                    'last_end' => $memory['last_end'], 'last_mood' => $memory['last_mood']];
            }
        }

        return $rows;
    }

    /**
     * Clears the Awww! memory of one NPC, or of every NPC with null, in the loaded save. Returns how many were cleared.
     */
    public static function forget(PluginContext $context, ?int $characterId): int
    {
        $cleared = 0;
        $ids = $characterId === null ? array_column(self::remembered($context), 'characterId') : [$characterId];
        foreach ($ids as $id) {
            $data = $context->npcData($id);
            if (array_key_exists('memory', $data)) {
                unset($data['memory']);
                $cleared += $context->setNpcData($id, $data) ? 1 : 0;
            }
        }

        return $cleared;
    }
}
