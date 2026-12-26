<?php
declare(strict_types=1);

namespace AwwwBridge;

use Chim\Managers\PluginManager\Api\Payload\ContextSectionsPayload;
use Chim\Managers\PluginManager\Api\Payload\DialogueRequestPayload;
use Chim\Managers\PluginManager\Api\TurnKind;
use Chim\Managers\ReferenceResolver\ReferenceField;
use Chim\Managers\ReferenceResolver\RuntimeId;
use InvalidArgumentException;

/** Carries only an exact target and load from native player admission to its prompt callback. */
final class TurnBinding
{
    /** @var array{playthrough_id:string,session_id:string,chain_id:string,rid:string,gamets:int}|null */
    private ?array $turn = null;

    public function observe(DialogueRequestPayload $payload): DialogueRequestPayload
    {
        $this->turn = null;
        $input = $payload->input;
        $routing = $input['routing'] ?? null;
        $dialogue = $input['dialogue'] ?? null;
        if ($payload->skipReason !== null || ($input['type'] ?? null) !== 'dialogue.request'
            || !is_array($routing) || !is_array($dialogue) || ($routing['target_mode'] ?? null) !== 'direct'
            || ($routing['reason'] ?? null) === 'plugin'
            || !in_array($dialogue['input_mode'] ?? null, ['standard', 'voice'], true)
            || isset($input['rechat_mode']) || isset($input['rechat_root'])
            || isset($input['rechat_ordinal']) || isset($input['rechat_child_mode'])) {
            return $payload;
        }
        try {
            $speaker = ReferenceField::readRid($dialogue, 'speaker', 'speaker_rid', 'actor');
            $rid = ReferenceField::readRid($routing, 'listener', 'listener_rid', 'actor');
        } catch (InvalidArgumentException) {
            return $payload;
        }

        $playthrough = $input['playthrough_id'] ?? null;
        $session = $input['session_id'] ?? null;
        $chain = $input['chain_id'] ?? null;
        $gamets = $input['gamets'] ?? null;
        if ($speaker === RuntimeId::PLAYER && is_string($rid) && $rid !== RuntimeId::PLAYER
            && $rid !== '00000000' && preg_match('/\A[0-9a-f]{8}\z/i', $rid) === 1
            && is_string($playthrough) && $playthrough !== '' && is_string($session) && $session !== ''
            && is_string($chain) && $chain !== '' && is_int($gamets) && $gamets >= 0) {
            $this->turn = [
                'playthrough_id' => $playthrough,
                'session_id' => $session,
                'chain_id' => $chain,
                'rid' => strtoupper($rid),
                'gamets' => $gamets,
            ];
        }

        return $payload;
    }

    /** Consume this observation. The journal must resolve its RID to the final prompt recipient. */
    public function current(ContextSectionsPayload $payload, ?array $active): ?string
    {
        $turn = $this->turn;
        if ($turn === null || $payload->turnKind() !== TurnKind::PLAYER) {
            return null;
        }
        $this->turn = null;
        if ($payload->speakerCharacterId !== null
            || $turn['playthrough_id'] !== $payload->playthroughId
            || $turn['chain_id'] !== $payload->chainId || $turn['gamets'] !== $payload->gamets
            || $turn['playthrough_id'] !== ($active['playthrough_id'] ?? null)
            || $turn['session_id'] !== ($active['session_id'] ?? null)) {
            return null;
        }

        return $turn['rid'];
    }
}
