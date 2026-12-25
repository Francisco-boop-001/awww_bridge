<?php

/**
 * Awww! to CHIM: Estrus encounters, verified outcries and spontaneous stage reactions.
 *
 * The game half (Scripts/Source/AwwwEstrusChim.psc) follows one Estrus OStim thread per caught NPC. It sends
 * plugin.awww-bridge.estrus_update for the start and each observed pose or climax count, and
 * plugin.awww-bridge.estrus_ended when the thread ends. The update events only move the NPC's encounter state in
 * npcData() and are never stored. The end event becomes the CHIM (Legacy) history line. While the encounter runs, and
 * for 30 minutes after it, the caught NPC's prompt gets the CHIM (Legacy) encounter text.
 *
 * Speech is asked for by the game with CHIM_API.RequestTurn and answered here in plugin.turn.requested: estrus_cry
 * claims one observed climax count once, estrus_reaction spends one stage window and rolls the reaction chance. Both
 * are short turns, so CHIM's own pacing, busy checks and cancellation apply. dialogue.reply.text keeps the cry
 * within the CHIM (Legacy) wording rules, and plugin.turn.completed returns an unspoken reaction's window once.
 * The wording and windows come from lib/estrus_text.php, copied from the CHIM (Legacy) bridge.
 */
declare(strict_types=1);

namespace AwwwBridge;

use Chim\Managers\PluginManager\Api\Payload\ContextSectionsPayload;
use Chim\Managers\PluginManager\Api\Payload\GameEventPayload;
use Chim\Managers\PluginManager\Api\Payload\ReplyTextPayload;
use Chim\Managers\PluginManager\Api\Payload\TurnCompletedEvent;
use Chim\Managers\PluginManager\Api\Payload\TurnRequestedPayload;
use Chim\Managers\PluginManager\Api\PluginContext;

require_once __DIR__ . '/../lib/estrus_text.php';

final class AwwwEstrus
{
    public const UPDATE_EVENT = 'plugin.awww-bridge.estrus_update';
    public const ENDED_EVENT = 'plugin.awww-bridge.estrus_ended';
    public const CRY_TURN = 'estrus_cry';
    public const REACTION_TURN = 'estrus_reaction';
    // The global store key with the real time of the last save load. Encounter state from before it is not shown.
    private const LOADED_KEY = 'estrus_loaded_at';
    private const MAX_CLAIMS = 64;

    public function __construct(private readonly PluginContext $context)
    {
    }

    /**
     * Moves the caught NPC's encounter state for an update or end event. Drops updates, and writes the end event's
     * history line for the caught NPC alone, as the CHIM (Legacy) bridge did.
     */
    public function receive(GameEventPayload $event): GameEventPayload
    {
        $type = $event->event['event_type'] ?? null;
        if ($type !== self::UPDATE_EVENT && $type !== self::ENDED_EVENT) {
            return $event;
        }
        $payload = is_array($event->event['payload'] ?? null) ? $event->event['payload'] : [];
        $observed = self::observation($payload, $type === self::ENDED_EVENT);
        $caught = $this->caught($event->event);
        $gamets = $event->event['gamets'] ?? null;
        if ($observed === null || $caught === null || !is_int($gamets) || !$this->enabled()) {
            return $event->drop();
        }
        $completed = null;
        $applied = AwwwBridgePlugin::updateNpcData($this->context, $caught['characterId'], static function (array $data) use ($observed, $gamets, &$completed): ?array {
            $next = self::advance(is_array($data['estrus'] ?? null) ? $data['estrus'] : [], $observed, $gamets, time());
            if ($next === null) {
                return null;
            }
            $completed = $next['completed'];
            $data['estrus'] = $next;
            return $data;
        });
        if (!$applied || $type === self::UPDATE_EVENT || $completed === null) {
            return $event->drop();
        }
        $payload['text'] = \awwwEstrusHistory($caught['name'], $completed);
        $present = array_values(array_filter($event->event['characters_present'] ?? [], static fn (mixed $character): bool =>
            is_array($character) && ($character['role'] ?? null) === 'caught'));

        return $event->withEvent(['payload' => $payload, 'characters_present' => $present] + $event->event);
    }

    /**
     * Returns the encounter lines for the answering NPC: its running encounter, or one that ended in the last 30
     * minutes, both only from the current load.
     *
     * @return list<string>
     */
    public function promptLines(ContextSectionsPayload $turn): array
    {
        if ($turn->npcCharacterId === null || !$this->enabled()) {
            return [];
        }
        $state = $this->context->npcData($turn->npcCharacterId)['estrus'] ?? null;
        $loadedAt = $this->context->globalStore()->get(self::LOADED_KEY, 0);
        $loadedAt = is_int($loadedAt) ? $loadedAt : 0;
        $now = time();
        $active = is_array($state['active'] ?? null) && ($state['active']['at'] ?? 0) >= $loadedAt &&
            \awwwEstrusFresh($state['active'], $now, AWWW_ESTRUS_ACTIVE_SECONDS) ? $state['active'] : null;
        $completed = is_array($state['completed'] ?? null) && ($state['completed']['at'] ?? 0) >= $loadedAt &&
            \awwwEstrusFresh($state['completed'], $now, AWWW_ESTRUS_AFTERMATH_SECONDS) ? $state['completed'] : null;
        $encounter = $active ?? $completed;
        if ($encounter === null) {
            return [];
        }
        // The wording of awwwEstrusPrompt() in the CHIM (Legacy) bridge.
        $reaction = $active !== null && ($active['count'] ?? 0) > 0
            ? ' Any involuntary cry goes into the air and has no addressee. Reply normally if someone speaks to you.'
            : '';

        return [
            \awwwEstrusEncounterPrompt($encounter, $active !== null),
            'You do not know who conjured or triggered this unless you witnessed it yourself. React in character to what is physically happening to you.' . $reaction,
        ];
    }

    /**
     * Answers the game's cry and reaction requests: a short line when the claim or the stage window is won,
     * otherwise a skip with the reason.
     */
    public function requested(TurnRequestedPayload $turn): TurnRequestedPayload
    {
        if (!in_array($turn->name(), [self::CRY_TURN, self::REACTION_TURN], true)) {
            return $turn->skip('not_an_estrus_turn');
        }
        if (!$this->enabled()) {
            return $turn->skip('estrus_off');
        }
        $encounterId = $turn->details['encounter'] ?? null;
        $count = $turn->details['count'] ?? null;
        $scene = is_string($turn->details['scene'] ?? null) ? \awwwEstrusScene($turn->details['scene']) : null;
        if (!is_string($encounterId) || !self::isEncounterId($encounterId) || !is_int($count) || $count < 0 || $scene === null) {
            return $turn->skip('bad_details');
        }

        return $turn->name() === self::CRY_TURN
            ? $this->cry($turn, $encounterId, $count)
            : $this->reaction($turn, $encounterId, $count, $scene);
    }

    /**
     * Keeps a cry within the CHIM (Legacy) wording rules and remembers each approved cry's words, so the next cries
     * of the encounter avoid them. A comment cannot be dropped here, so its line is kept as written.
     */
    public function replyText(ReplyTextPayload $line): ReplyTextPayload
    {
        if ($line->npcCharacterId === null || $line->index !== 0) {
            return $line;
        }
        $state = $this->context->npcData($line->npcCharacterId)['estrus'] ?? null;
        $pending = is_array($state['pending'] ?? null) ? $state['pending'] : null;
        $now = time();
        if ($pending === null || !is_int($pending['at'] ?? null) || $now - $pending['at'] < 0 || $now - $pending['at'] > AWWW_ESTRUS_REACTION_LIFETIME) {
            return $line;
        }
        // An end may have moved the claimed encounter to completed since the claim, as in awwwEstrusApproveCry().
        $slot = self::slotOf($state, $pending['encounter'] ?? null);
        $encounter = $slot === null ? null : $state[$slot];
        $approved = null;
        if ($pending['kind'] === self::CRY_TURN && $encounter !== null) {
            $npcName = (string) ($this->context->core()->npcs()->get($line->npcCharacterId)['name'] ?? '');
            $player = trim((string) ($this->context->core()->player()->summary()['name'] ?? ''));
            $approved = \awwwEstrusCryLine(self::prepared($line->npcCharacterId, $npcName, $encounter, (int) $pending['count']),
                trim($line->text), [$player, explode(' ', $player, 2)[0], $npcName]);
        }
        AwwwBridgePlugin::updateNpcData($this->context, $line->npcCharacterId, static function (array $data) use ($pending, $approved): ?array {
            $state = $data['estrus'] ?? null;
            if (!is_array($state) || ($state['pending'] ?? null) !== $pending) {
                return null;
            }
            unset($state['pending']);
            $slot = self::slotOf($state, $pending['encounter']);
            // As in CHIM (Legacy), a breath is not remembered.
            if ($approved !== null && $slot !== null && !\awwwEstrusVocalization($approved)) {
                $recent = $state[$slot]['recent_cries'] ?? [];
                $recent[] = \awwwEstrusReactionSignature($approved);
                $state[$slot]['recent_cries'] = array_slice($recent, -8);
            }
            $data['estrus'] = $state;
            return $data;
        });

        return $approved === null || $approved === '' || $approved === $line->text ? $line : $line->withText($approved);
    }

    /**
     * Gives an unspoken reaction's stage window back once, for 45 seconds, as the CHIM (Legacy) bridge did when a cry or
     * a dialogue turn interrupted one. A returned window always speaks and keeps no slot, so it never comes back twice.
     */
    public function completed(TurnCompletedEvent $done): void
    {
        if ($done->eventType !== 'plugin.awww-bridge.' . self::REACTION_TURN || $done->status === TurnCompletedEvent::SPOKEN ||
            $done->speakerCharacterId === null) {
            return;
        }
        $turnId = $done->turnId;
        AwwwBridgePlugin::updateNpcData($this->context, $done->speakerCharacterId, static function (array $data) use ($turnId): ?array {
            $state = $data['estrus'] ?? null;
            if (!is_array($state['active'] ?? null)) {
                return null;
            }
            $active = $state['active'];
            if (!\awwwEstrusReturnOpportunity($active, $turnId, time())) {
                return null;
            }
            $state['active'] = $active;
            if (($state['pending']['turn'] ?? null) === $turnId) {
                unset($state['pending']);
            }
            $data['estrus'] = $state;
            return $data;
        });
    }

    /**
     * Notes the real time of a save load: an encounter written before it belongs to another moment of play.
     */
    public function loaded(): void
    {
        $this->context->globalStore()->set(self::LOADED_KEY, time());
    }

    /**
     * Claims one observed climax count once, in the running encounter or one that ended moments ago.
     */
    private function cry(TurnRequestedPayload $turn, string $encounterId, int $count): TurnRequestedPayload
    {
        if ($this->context->setting('estrus_cries') !== true) {
            return $turn->skip('cries_off');
        }
        $claimed = null;
        $turnId = $turn->turnId;
        AwwwBridgePlugin::updateNpcData($this->context, $turn->speakerCharacterId, static function (array $data) use ($encounterId, $count, $turnId, &$claimed): ?array {
            $claimed = null;
            $state = is_array($data['estrus'] ?? null) ? $data['estrus'] : [];
            $now = time();
            $slot = self::slotOf($state, $encounterId);
            $encounter = $slot === null ? null : $state[$slot];
            if ($encounter === null || $count < 1 || ($encounter['count'] ?? 0) > $count || \awwwEstrusCryWasClaimed($encounter, $count) ||
                ($slot === 'completed' && $now - ($encounter['ended_at'] ?? 0) > AWWW_ESTRUS_CRY_MAX_AGE_SECONDS)) {
                return null;
            }
            // The request can reach chim before the update event with the same count.
            if ($count > ($encounter['count'] ?? 0)) {
                \awwwEstrusInterruptReaction($encounter, $now);
                $encounter['count'] = $count;
                $encounter['count_at'] = $now;
            } elseif ($now - ($encounter['count_at'] ?? $now) > AWWW_ESTRUS_CRY_MAX_AGE_SECONDS) {
                return null;
            }
            $encounter['cry_claims'] = array_slice([...($encounter['cry_claims'] ?? []), $count], -self::MAX_CLAIMS);
            $state[$slot] = $encounter;
            $state['pending'] = ['kind' => self::CRY_TURN, 'turn' => $turnId, 'at' => $now,
                'encounter' => $encounterId, 'count' => $count];
            $claimed = ['encounter' => $encounter, 'ended' => $slot === 'completed'];
            $data['estrus'] = $state;
            return $data;
        });
        if ($claimed === null) {
            return $turn->skip('cry_not_current');
        }
        $source = \awwwEstrusSource($claimed['encounter']['set'] ?? null) ?? 'something unseen';
        // The wording of the CHIM (Legacy) bridge's ext_awww_estrus_cry prompt (server/prompts.php).
        $opening = $claimed['ended']
            ? "Your encounter with {$source} has ended. This is a brief involuntary reaction to what just happened. "
            : "You are caught by {$source}, the cause of your involuntary climax. ";
        $instruction = $opening . 'Let out one unexpected cry of ecstasy into the air. It has no addressee. ' .
            'Use a few words of your own, at most eight in one breath. ' .
            'Let your personality shape the delivery, from restrained to startled. ' .
            \awwwEstrusCryDirection(self::prepared($turn->speakerCharacterId, $turn->speakerName, $claimed['encounter'], $count)) .
            ' Use fresh, direct language. Avoid recurring metaphors, prayers and refrains. ' .
            'No names, second person, requests, narration, actions or follow-up.';

        return $turn->speak($instruction, ['max_words' => 8]);
    }

    /**
     * Spends one stage window of the running encounter and rolls the reaction chance, as the CHIM (Legacy) bridge did.
     *
     * @param array{0: string, 1: string} $scene
     */
    private function reaction(TurnRequestedPayload $turn, string $encounterId, int $count, array $scene): TurnRequestedPayload
    {
        // Papyrus may change the case of a string value. CHIM (Legacy) also read the mode without case.
        $mode = is_string($turn->details['mode'] ?? null) ? strtolower($turn->details['mode']) : null;
        if (!in_array($mode, ['entry', 'retry', 'hold'], true)) {
            return $turn->skip('bad_details');
        }
        $chance = $this->context->setting('estrus_reaction_chance');
        $cooldown = $this->context->setting('estrus_reaction_cooldown');
        $chance = is_int($chance) && $chance >= 0 && $chance <= 100 ? $chance : 60;
        $cooldown = is_int($cooldown) && $cooldown >= 1 && $cooldown <= 86400 ? $cooldown : AWWW_ESTRUS_REACTION_COOLDOWN;
        $outcome = null;
        $turnId = $turn->turnId;
        AwwwBridgePlugin::updateNpcData($this->context, $turn->speakerCharacterId, static function (array $data) use (
            $encounterId, $count, $scene, $mode, $chance, $cooldown, $turnId, &$outcome
        ): ?array {
            $outcome = null;
            $state = is_array($data['estrus'] ?? null) ? $data['estrus'] : [];
            $active = is_array($state['active'] ?? null) ? $state['active'] : null;
            $now = time();
            if ($active === null || ($active['id'] ?? null) !== $encounterId || ($active['set'] ?? null) !== $scene[0] ||
                ($active['stage'] ?? null) !== $scene[1] || ($active['count'] ?? 0) !== $count) {
                $outcome = 'reaction_not_current';
                return null;
            }
            $hold = $mode === 'hold';
            $slot = \awwwEstrusReactionSlot($active, $hold, $now, $cooldown, $mode === 'retry');
            if ($slot === null) {
                $outcome = 'no_reaction_window';
                return null;
            }
            // As awwwEstrusPrepareReaction() in CHIM (Legacy): a returned window always speaks and cannot come back
            // again, and every claim drops an older turn's window. A losing roll still spends this window.
            $deferred = \awwwEstrusDeferredSlot($active, $now) === $slot;
            unset($active['deferred'], $active['reaction_slot'], $active['interrupted']);
            $active['reactions'][$slot] = $hold ? $now : true;
            if ($hold) {
                $active['hold_seq'] = $active['seq'] ?? 0;
                $active['reactions'][\awwwEstrusBaseStage($active['stage']) . '_hold'] = $now;
            }
            if (!$deferred && !\awwwEstrusReactionWins($chance, random_int(1, 100))) {
                $outcome = 'lost_roll';
            } else {
                if (!$deferred) {
                    $active['reaction_slot'] = $slot;
                }
                $active['reaction_at'] = $now;
                $active['reaction_id'] = $turnId;
                $state['pending'] = ['kind' => self::REACTION_TURN, 'turn' => $turnId, 'at' => $now,
                    'encounter' => $encounterId, 'count' => $count];
                $outcome = ['active' => $active, 'hold' => $hold, 'deferred' => $deferred];
            }
            $state['active'] = $active;
            $data['estrus'] = $state;
            return $data;
        });
        if (!is_array($outcome)) {
            return $turn->skip(is_string($outcome) ? $outcome : 'reaction_not_saved');
        }
        $active = $outcome['active'];
        // The wording of the CHIM (Legacy) bridge's ext_awww_estrus_reaction prompt (server/prompts.php).
        $source = \awwwEstrusSource($active['set']);
        $phase = \awwwEstrusPhase($active['set'], $active['stage'], true, true);
        $timing = $outcome['hold'] ? 'This has been going on for a while. ' : '';
        $direction = \awwwEstrusReactionDirection($active['stage'], $outcome['hold']);
        if ($outcome['deferred']) {
            $direction .= ' A quieter moment opens. React to what is still happening now.';
        }
        $instruction = "The cause is {$source}. {$phase} {$timing}{$direction} React aloud in your own voice and personality. " .
            'Find fresh words and rhythm. Avoid repeating earlier openings, imagery, prayers or refrains. ' .
            'Give one brief spontaneous reaction, up to two short sentences and 18 words total. ' .
            'It has no addressee. No names, second person, requests, replies, narration or actions. ' .
            'Do not assume anyone caused this or is present. Do not describe or imitate a climax. ' .
            'Speak a short thought in words. A gasp alone is not a comment.';

        return $turn->speak($instruction, ['max_words' => 18]);
    }

    /**
     * Applies one checked update or end to the NPC's encounter state, as awwwEstrusAdvance() did in the CHIM (Legacy)
     * bridge, or returns null for a repeat, an older or out-of-order event, or another encounter's event.
     *
     * @param array<string, mixed> $state
     * @param array<string, mixed> $event
     * @return array<string, mixed>|null
     */
    public static function advance(array $state, array $event, int $gamets, int $now): ?array
    {
        $active = is_array($state['active'] ?? null) ? $state['active'] : null;
        $completed = is_array($state['completed'] ?? null) ? $state['completed'] : null;
        if ($event['kind'] === 'start') {
            if ($event['seq'] !== 1 || ($active['id'] ?? null) === $event['encounter'] || ($completed['id'] ?? null) === $event['encounter'] ||
                !isset($event['set'])) {
                return null;
            }
            $active = ['id' => $event['encounter'], 'set' => $event['set'], 'started_at' => $now];
        } elseif ($active === null || ($active['id'] ?? null) !== $event['encounter'] || $event['seq'] <= ($active['seq'] ?? 0) ||
            $gamets < ($active['gamets'] ?? 0)) {
            return null;
        } else {
            $scene = isset($event['scene']) ? \awwwEstrusScene($event['scene']) : null;
            if ($scene !== null && $scene[0] !== $active['set']) {
                return null;
            }
            if ($scene !== null) {
                if (\awwwEstrusBaseStage($active['stage'] ?? '') !== \awwwEstrusBaseStage($scene[1])) {
                    // Delivery may trail one forward step. A reversal must never revive old speech.
                    if (!\awwwEstrusNextPhase($scene[0], $active['stage'] ?? '', $scene[1])) {
                        unset($active['reaction_id']);
                    }
                    unset($active['reaction_slot'], $active['deferred'], $active['interrupted']);
                    $active['phase_at'] = $now;
                }
                $active['stage'] = $scene[1];
            }
            if (isset($event['count'])) {
                if ($event['count'] > ($active['count'] ?? 0)) {
                    \awwwEstrusInterruptReaction($active, $now);
                    $active['count_at'] = $now;
                }
                $active['count'] = max($active['count'] ?? 0, $event['count']);
            }
        }
        $active['seq'] = $event['seq'];
        $active['gamets'] = $gamets;
        $active['at'] = $now;
        if ($event['kind'] === 'end') {
            $completed = $active;
            unset($completed['recent_reactions'], $completed['reaction_id'], $completed['reaction_slot'], $completed['deferred'],
                $completed['interrupted'], $completed['reactions']);
            $completed['ended_at'] = $now;
            $completed['escape_started'] = $event['escape_started'] ?? null;
            $active = null;
        }
        $next = ['active' => $active, 'completed' => $completed];
        if (isset($state['pending'])) {
            $next['pending'] = $state['pending'];
        }

        return $next;
    }

    /**
     * Returns the checked fields of an update or end event, or null when one is missing or out of range.
     *
     * @param array<string, mixed> $payload
     * @return array{kind: string, encounter: string, seq: int, set?: string, scene?: string, count?: int, escape_started?: bool}|null
     */
    public static function observation(array $payload, bool $ended): ?array
    {
        $kind = $ended ? 'end' : (is_string($payload['kind'] ?? null) ? strtolower($payload['kind']) : null);
        $encounter = $payload['encounter'] ?? null;
        $seq = $payload['seq'] ?? null;
        if (!in_array($kind, $ended ? ['end'] : ['start', 'sample'], true) || !is_string($encounter) || !self::isEncounterId($encounter) ||
            !is_int($seq) || $seq < 1 || $seq > 2147483647) {
            return null;
        }
        $observed = ['kind' => $kind, 'encounter' => $encounter, 'seq' => $seq];
        $set = is_string($payload['set'] ?? null) ? strtolower($payload['set']) : null;
        if ($kind === 'start') {
            if (!in_array($set, [...AWWW_ESTRUS_LONG_SETS, ...AWWW_ESTRUS_SHORT_SETS], true)) {
                return null;
            }
            return $observed + ['set' => $set];
        }
        if (array_key_exists('scene', $payload)) {
            if (!is_string($payload['scene']) || strlen($payload['scene']) > 48) {
                return null;
            }
            $observed['scene'] = strtolower($payload['scene']);
        }
        if (array_key_exists('count', $payload)) {
            if (!is_int($payload['count']) || $payload['count'] < 0 || $payload['count'] > 2147483647) {
                return null;
            }
            $observed['count'] = $payload['count'];
        }
        if ($ended && ($payload['escape_started'] ?? false) === true) {
            $observed['escape_started'] = true;
        }

        return $observed;
    }

    /**
     * Tells whether an encounter id is the game's "<load nonce>-<encounter number>".
     */
    private static function isEncounterId(string $id): bool
    {
        return preg_match('/\A([1-9][0-9]{0,9})-([1-9][0-9]{0,9})\z/', $id, $parts) === 1 &&
            (int) $parts[1] <= 2147483647 && (int) $parts[2] <= 2147483647;
    }

    /**
     * Returns 'active' or 'completed', whichever slot holds the encounter with this id, or null when neither does.
     *
     * @param array<string, mixed> $state
     */
    private static function slotOf(array $state, mixed $encounterId): ?string
    {
        if (!is_string($encounterId)) {
            return null;
        }
        foreach (['active', 'completed'] as $slot) {
            if (is_array($state[$slot] ?? null) && ($state[$slot]['id'] ?? null) === $encounterId) {
                return $slot;
            }
        }

        return null;
    }

    /**
     * Returns the cry details the copied voice rules read: the speaker, the encounter key, the count and recent cries.
     *
     * @param array<string, mixed> $encounter
     * @return array{name: string, key: array{0: int, 1: string, 2: string, 3: null}, count: int, recent: list<list<string>>}
     */
    private static function prepared(int $characterId, string $name, array $encounter, int $count): array
    {
        return ['name' => $name, 'key' => [$characterId, (string) $characterId, (string) $encounter['id'], null], 'count' => $count,
            'recent' => $encounter['recent_cries'] ?? []];
    }

    /**
     * Returns the caught NPC of an event as its CHIM character id and name, or null when CHIM does not know it.
     *
     * @param array<string, mixed> $event
     * @return array{characterId: int, name: string}|null
     */
    private function caught(array $event): ?array
    {
        foreach (is_array($event['characters_present'] ?? null) ? $event['characters_present'] : [] as $character) {
            if (is_array($character) && ($character['role'] ?? null) === 'caught' && is_string($character['rid'] ?? null)) {
                $npc = $this->context->core()->npcs()->byRid($character['rid']);
                if ($npc !== null) {
                    return ['characterId' => $npc['characterId'], 'name' => $npc['name']];
                }
            }
        }

        return null;
    }

    private function enabled(): bool
    {
        return $this->context->setting('estrus_enabled') === true;
    }
}
