<?php
declare(strict_types=1);

namespace Awww\Estrus;

use Chim\Managers\PluginManager\Api\{PluginContext, PluginRoute, TurnKind};
use Chim\Managers\PluginManager\Api\Payload\{ApiResponse, ContextSectionsPayload, DialogueReplyCompletedEvent,
    DialogueRequestPayload, SettingsChangedEvent, TurnCompletedEvent, TurnRequestedPayload, UnpromptedDecisionPayload};

final class Gateway
{
    private const REFUSE = ['accepted'=>0, 'step'=>0, 'ticket'=>'', 'kind'=>'', 'wait'=>0];

    public readonly Field $field;

    public function __construct(private readonly PluginContext $host, private readonly Storage $store,
        private readonly \Closure $pushProof)
    {
        $this->field = new Field($host, $store);
    }

    public function status(PluginRoute $route): ApiResponse
    {
        if (!$route->fromGame()) {
            return new ApiResponse(403, ['error'=>'game_only']);
        }
        $ledger = $this->store->read();
        $idle = ['phase'=>'idle', 'last'=>'none', 'heard'=>0, 'pending'=>0];
        if (!$ledger || !Storage::matches($ledger, $route->game)) {
            return new ApiResponse(200, $idle);
        }
        $id = $ledger['current'];
        if (!$id || !isset($ledger['members'][$id])) {
            return new ApiResponse(200, $idle);
        }
        $row = $ledger['members'][$id];
        $stats = Encounter::status($row['state'], time());
        if (!$stats || $this->store->resolve($row['rid']) !== $id || !$this->store->current($ledger)) {
            return new ApiResponse(200, $idle);
        }
        return new ApiResponse(200, ['phase'=>$stats['active'] ? 'active' : 'ended',
            'last'=>$stats['last'], 'heard'=>$stats['heard'], 'pending'=>$stats['pending'],
            'delivery'=>Encounter::delivery($row['state'], time())]);
    }

    /** Direct alternative to the free-text Interact planner. No action or permission is recorded here. */
    public function control(PluginRoute $route): ApiResponse
    {
        $no = new ApiResponse(200,['queued'=>0]);
        if (!$route->fromGame()) {
            return new ApiResponse(403,['queued'=>0]);
        }
        $body = strlen($route->body) <= 64 ? $route->json() : null;
        if (!is_string($op = $body['op'] ?? null) || count($body) !== 1) {
            return $no;
        }
        $wire = ['op'=>$op];
        if (in_array($op,['keep_watch','give_space','drill_mark','drill_stop'],true)) {
            $ledger = $this->store->read();
            if (!$ledger || !Storage::matches($ledger,$route->game)) {
                return $no;
            }
            if (str_starts_with($op,'drill_')) {
                $plan = $ledger['practice']['plan'] ?? null;
                if (!$plan || ($op === 'drill_mark' && ($plan['until'] <= time()
                    || !in_array($plan['state'],['mark','back','demo'],true)))) {
                    return $no;
                }
                $wire['key'] = $plan['key'];
            } else {
                $id = $ledger['current'];
                $row = $ledger['members'][$id] ?? null;
                if (!$row || $row['mode'] !== 0 || !Encounter::status($row['state'],time())
                    || !empty($ledger['field'][$id]['signal'])) {
                    return $no;
                }
                $wire += ['run'=>$row['run'],'ref'=>$row['ref']];
            }
        } elseif (!in_array($op,['agreement','decline_agreement','cancel_agreement','follow_up','task'],true)
            || !$this->host->setting('promises')) {
            return $no;
        }
        $scope = ['p'=>$route->game['playthrough_id'] ?? null,'s'=>$route->game['session_id'] ?? null];
        if (!$this->store->current($scope)) {
            return $no;
        }
        return new ApiResponse(200,['queued'=>(int)$this->host->game()->sendModEvent('control',$wire)]);
    }

    public function pacing(PluginRoute $route): ApiResponse
    {
        if (!$route->fromGame()) {
            return new ApiResponse(403, []);
        }
        $config = $this->host->core()->config();
        return new ApiResponse(200, ['gap'=>$config->get('dialogue.unprompted.min_gap_seconds'),
            'cap'=>$config->get('dialogue.unprompted.max_per_10_minutes')]);
    }

    // A deferred handoff never retires the ticket or proves in-game delivery.
    public function handoff(TurnCompletedEvent $turn): void
    {
        if ($turn->source !== 'request' || $turn->status !== TurnCompletedEvent::SPOKEN || !$turn->speakerCharacterId) {
            return;
        }
        $this->store->edit(static function (array &$ledger) use ($turn) {
            $id = $turn->speakerCharacterId;
            $ticket = $ledger['members'][$id]['state']['pending'] ?? null;
            if ($ticket && $ledger['p'] === $turn->playthroughId
                && $ticket['claim_state'] === 'claimed' && $ticket['turn_id'] === strtolower($turn->turnId)
                && $turn->eventType === 'plugin.awww-estrus.'.$ticket['kind']) {
                $ledger['members'][$id]['state']['pending']['sent'] = true;
            }
        });
    }

    private function settings(): array
    {
        $values = [];
        foreach (['cries', 'reactions', 'chance', 'cooldown', 'aftermath'] as $name) {
            $values[$name] = $this->host->setting($name);
        }
        return $values;
    }

    public function settingsChanged(SettingsChangedEvent $change): void
    {
        $minutes = $change->new['aftermath'] ?? null;
        if (!is_int($minutes)) {
            return;
        }
        // An in-flight request can still have the previous host settings. Revoke via the shared store.
        $this->store->edit(static function (array &$ledger) use ($minutes) {
            foreach ($ledger['members'] as &$member) {
                if ($member['mode'] !== 0) {
                    Encounter::restrictRecall($member['state'], $minutes);
                    unset($member['dialogue']);
                }
            }
            Field::sync($ledger);
        });
    }

    private static function rid(mixed $ref): ?string
    {
        if (!is_int($ref) || $ref < -2147483648 || $ref > 2147483647 || in_array($ref, [0, 20, -1], true)) {
            return null;
        }
        return sprintf('%08X', $ref & 0xffffffff);
    }

    public function pulse(PluginRoute $route): ApiResponse
    {
        if (!$route->fromGame()) {
            return new ApiResponse(403, self::REFUSE);
        }
        $body = strlen($route->body) <= 2048 ? $route->json() : null;
        $rid = self::rid($body['ref'] ?? null);
        $run = $body['run'] ?? null;
        if ($rid === null || !is_int($run) || $run < 1) {
            return new ApiResponse(200, self::REFUSE);
        }
        $response = $this->store->edit(function (array &$ledger) use ($body, $route, $rid, $run) {
            if (!Storage::matches($ledger, $route->game) || $run < $ledger['run']) {
                return null;
            }
            $new = $run > $ledger['run'];
            if ($new && (($body['mode'] ?? null) !== 0 || ($body['step'] ?? null) !== 1)) {
                return null;
            }
            $id = $this->store->resolve($rid);
            if ($id === null || (!$new && ($ledger['current'] !== $id || $ledger['members'][$id]['rid'] !== $rid))) {
                return null;
            }
            $row = $new ? ['rid'=>$rid, 'ref'=>$body['ref'], 'run'=>$run, 'state'=>[]] : $ledger['members'][$id];
            $before = $row['state'];
            $response = Encounter::pulse($row['state'], $body, time(), $this->settings(),
                fn() => $this->host->core()->config()->get('dialogue.unprompted.min_gap_seconds'));
            if ($response['accepted'] !== 1) {
                return null;
            }
            if ($new) {
                // The listener owns one actor. Keep only completed placed-actor recollections from prior runs.
                foreach ($ledger['members'] as $k => $old) {
                    if ($id === $k || $old['rid'] === $rid || str_starts_with($old['rid'], 'FF') || !in_array($old['mode'], [1,2,4], true)) {
                        unset($ledger['members'][$k]);
                    }
                }
                $ledger['run'] = $run;
                $ledger['current'] = $id;
            }
            // A pending FF challenge or a proof already accepted belongs to that exact observation.
            if (isset($row['dialogue']) && str_starts_with($rid, 'FF')
                && ($before['mode'] !== $row['state']['mode'] || $before['scene'] !== $row['state']['scene']
                    || $before['count'] !== $row['state']['count'])) {
                unset($row['dialogue']);
            }
            $row['mode'] = $body['mode'];
            if (!empty($row['forgotten'])) {
                Encounter::restrictRecall($row['state'],0);
            }
            $ledger['members'][$id] = $row;
            if (count($ledger['members']) > 12) {
                uasort($ledger['members'], static fn($a,$b) => $a['run'] <=> $b['run']);
                $ledger['members'] = array_slice($ledger['members'], -12, null, true);
            }
            Field::sync($ledger);
            // A busy retry or the next queued opportunity must wait for a new poll. Never call
            // RequestTurn recursively from a refusal or transport failure callback.
            if (isset($body['result']) && $body['result'] <= 0 && $response['ticket'] !== '') {
                $response['ticket'] = $response['kind'] = '';
                $attempt = $row['state']['pending']['refusals'] ?? 1;
                $delay = match ($attempt) { 2 => 2, 3 => 4, default => 1 };
                $response['wait'] = min($delay, max(1, $row['state']['pending']['expires_at'] - time()));
            }
            return $response;
        });
        return new ApiResponse(200, $response ?? self::REFUSE);
    }

    /** An Estrus verdict may arrive long after OStim released the listener, including during another actor's run. */
    public function outcome(PluginRoute $route): ApiResponse
    {
        if (!$route->fromGame()) {
            return new ApiResponse(403, ['accepted'=>0]);
        }
        $body = strlen($route->body) <= 256 ? $route->json() : null;
        $rid = self::rid($body['ref'] ?? null);
        $run = $body['run'] ?? null;
        $mode = $body['mode'] ?? null;
        if ($rid === null || count($body) !== 3 || !is_int($run) || $run < 1 || !in_array($mode,[1,2],true)) {
            return new ApiResponse(200, ['accepted'=>0]);
        }
        $ok = $this->store->edit(function (array &$ledger) use ($route, $rid, $run, $mode) {
            if (!Storage::matches($ledger, $route->game)) {
                return false;
            }
            $id = $this->store->resolve($rid);
            $entry = $ledger['members'][$id] ?? null;
            if (!$entry || $entry['run'] !== $run || $entry['rid'] !== $rid || $entry['mode'] !== 4) {
                return false;
            }
            return Encounter::outcome($ledger['members'][$id]['state'], $mode, time(), $this->host->setting('aftermath'));
        });
        return new ApiResponse(200, ['accepted'=>(int)$ok]);
    }

    public function turn(TurnRequestedPayload $turn): TurnRequestedPayload
    {
        $kind = match ($turn->eventType) {
            'plugin.awww-estrus.cry' => 'cry',
            'plugin.awww-estrus.stage' => 'stage',
            default => null,
        };
        $ticket = $turn->details['ticket'] ?? null;
        if ($kind === null || !is_string($ticket) || $ticket === '' || strlen($ticket) > 128
            || count($turn->details) !== 1 || $turn->inCombat || $turn->skipReason !== null) {
            return $turn->skip('invalid_offer');
        }
        $answer = $this->store->edit(function (array &$ledger) use ($turn, $ticket, $kind) {
            $id = $turn->speakerCharacterId;
            if ($turn->playthroughId !== $ledger['p'] || $ledger['current'] !== $id
                || $this->store->resolve($ledger['members'][$id]['rid']) !== $id) {
                return null;
            }
            $line = Encounter::claim($ledger['members'][$id]['state'], strtolower($ticket), $kind,
                strtolower($turn->turnId), time(), $this->settings());
            if ($line === null) {
                return null;
            }
            return $turn->speak($line['instruction'], ['situation'=>$line['situation'], 'max_words'=>$line['max_words']]);
        });
        return $answer ?? $turn->skip('stale_offer');
    }

    public function generated(DialogueReplyCompletedEvent $reply): void
    {
        if ($reply->turnKind() !== TurnKind::PLUGIN_TURN || $reply->turnId === null || $reply->npcCharacterId === null) {
            return;
        }
        $this->store->edit(static function (array &$ledger) use ($reply) {
            $id = $reply->npcCharacterId;
            if ($ledger['p'] === $reply->playthroughId && isset($ledger['members'][$id])) {
                Encounter::generated($ledger['members'][$id]['state'], strtolower($reply->turnId), $reply->text, time());
            }
        });
    }

    /** Capture the actual requested RID before a player turn loses it at the context-section boundary. */
    public function request(DialogueRequestPayload $request): DialogueRequestPayload
    {
        $this->field->reset();
        $in = $request->input;
        $route = $in['routing'] ?? [];
        $typed = $route['listener'] ?? null;
        $plain = $route['listener_rid'] ?? null;
        $rid = $typed['rid'] ?? $plain;
        $chain = $in['chain_id'] ?? null;
        if ($request->skipReason !== null || ($route['target_mode'] ?? '') !== 'direct'
            || ($in['dialogue']['speaker']['rid'] ?? $in['dialogue']['speaker_rid'] ?? '') !== '00000014'
            || ($in['dialogue']['speaker_rid'] ?? '00000014') !== '00000014'
            || !in_array($in['dialogue']['input_mode'] ?? null,['standard','voice'],true)
            || !is_string($chain) || $chain === '' || strlen($chain) > 128
            || !is_string($rid) || !preg_match('/\A[0-9a-f]{8}\z/i', $rid)
            || ($typed !== null && ($typed['reference_type'] ?? null) !== 'actor')
            || ($plain !== null && $plain !== $rid)) {
            return $request;
        }
        $rid = strtoupper($rid);
        $this->field->focus($in,$rid,$chain);
        $saved = $this->store->read();
        if (!$saved || !Storage::matches($saved, $in) || !in_array($rid, array_column($saved['members'], 'rid'), true)) {
            return $request;
        }
        $this->store->edit(function (array &$ledger) use ($in, $rid, $chain) {
            if (!Storage::matches($ledger, $in)) {
                return null;
            }
            $id = $this->store->resolve($rid);
            if ($id === null || ($ledger['members'][$id]['rid'] ?? null) !== $rid) {
                return null;
            }
            $row =& $ledger['members'][$id];
            if (Encounter::context($row['state'], time(), $this->host->setting('aftermath')) === null) {
                return null;
            }
            $dynamic = str_starts_with($rid, 'FF');
            $row['dialogue'] = ['chain'=>$chain, 'nonce'=>'', 'until'=>microtime(true)+3, 'ready'=>!$dynamic];
        });
        return $request;
    }

    public function proof(PluginRoute $route): ApiResponse
    {
        if (!$route->fromGame()) {
            return new ApiResponse(403, ['accepted'=>0]);
        }
        $body = strlen($route->body) <= 512 ? $route->json() : null;
        $nonce = $body['nonce'] ?? null;
        if (!is_string($nonce) || !preg_match('/\A[0-9a-f]{32}\z/i', $nonce) || count($body) !== 6) {
            return new ApiResponse(200, ['accepted'=>0]);
        }
        $ok = $this->store->edit(function (array &$ledger) use ($route, $body, $nonce) {
            $id = $ledger['current'];
            $row = $ledger['members'][$id] ?? null;
            $target = $row['dialogue'] ?? null;
            if (!Storage::matches($ledger, $route->game) || !$target || $target['ready'] || $target['nonce'] === ''
                || $target['until'] < microtime(true) || $row['ref'] !== ($body['ref'] ?? null)
                || $row['run'] !== ($body['run'] ?? null) || !str_starts_with($row['rid'], 'FF')
                || !hash_equals($target['nonce'], strtolower($nonce)) || $this->store->resolve($row['rid']) !== $id) {
                return false;
            }
            $live = $row['mode'] === 0;
            if (($body['active'] ?? null) !== (int)$live || !is_string($body['scene'] ?? null)
                || strtolower($body['scene']) !== ($live ? $row['state']['scene'] : '')
                || ($body['count'] ?? null) !== ($live ? $row['state']['count'] : -1)) {
                return false;
            }
            $ledger['members'][$id]['dialogue']['ready'] = true;
            return true;
        });
        return new ApiResponse(200, ['accepted'=>(int)$ok]);
    }

    private static function targeted(?array $ledger, ContextSectionsPayload $payload): bool
    {
        $target = $ledger['members'][$payload->npcCharacterId]['dialogue'] ?? null;
        return $target && $ledger['p'] === $payload->playthroughId && $payload->chainId === $target['chain']
            && $target['until'] >= microtime(true);
    }

    public function sections(ContextSectionsPayload $payload): ContextSectionsPayload
    {
        if ($payload->turnKind() !== TurnKind::PLAYER || $payload->npcCharacterId === null || $payload->chainId === null) {
            return $payload;
        }
        $end = hrtime(true) + 280_000_000;
        $ledger = $this->store->read();
        if (!self::targeted($ledger, $payload)) {
            return $this->field->secondary($payload);
        }
        $id = $payload->npcCharacterId;
        $row = $ledger['members'][$id];
        if (!$this->store->directReply(null,$ledger,$payload->chainId,$row['rid'],$id)) {
            return $payload;
        }
        if (!$row['dialogue']['ready']) {
            // request.php sent HTTP 202 before building these sections. The game's ordered API worker
            // can now send the reply. Release the database lock before pushing or waiting.
            $challenge = $this->store->edit(static function (array &$fresh) use ($payload, $id) {
                if (!self::targeted($fresh, $payload)) {
                    return null;
                }
                $member =& $fresh['members'][$id];
                if ($member['dialogue']['nonce'] !== '' || $member['dialogue']['ready']) {
                    return null;
                }
                $nonce = bin2hex(random_bytes(16));
                $member['dialogue']['nonce'] = $nonce;
                $member['dialogue']['until'] = min(microtime(true)+0.28, $member['dialogue']['until']);
                return ['nonce'=>$nonce, 'ref'=>$member['ref'], 'run'=>$member['run']];
            });
            if (!$challenge || !($this->pushProof)($challenge, $end)) {
                return $payload;
            }
            do {
                $ledger = $this->store->read();
                if (!self::targeted($ledger, $payload) || hrtime(true) >= $end) {
                    return $payload;
                }
                $row = $ledger['members'][$id];
                if ($row['dialogue']['ready']) {
                    break;
                }
                usleep(15_000);
            } while (hrtime(true) < $end);
            if (!$row['dialogue']['ready']) {
                return $payload;
            }
        }
        $line = $this->store->edit(function (array &$fresh) use ($payload, $row) {
            if (!self::targeted($fresh, $payload) || $fresh['members'][$payload->npcCharacterId]['dialogue'] !== $row['dialogue']) {
                return null;
            }
            $row =& $fresh['members'][$payload->npcCharacterId];
            if (!$row['dialogue']['ready'] || $this->store->resolve($row['rid']) !== $payload->npcCharacterId
                || !$this->store->directReply(null,$fresh,$payload->chainId,$row['rid'],$payload->npcCharacterId)) {
                return null;
            }
            unset($row['dialogue']);
            $context = Encounter::context($row['state'], time(), $this->host->setting('aftermath'));
            return $context === null ? null : $context.$this->field->subject($fresh,$payload->npcCharacterId,$payload->chainId);
        });
        return $line === null ? $payload : $payload->withPluginSection('awww_estrus', [$line]);
    }

    /** Yield only this actor's idle opportunities while one of their own reactions is pending. */
    public function floor(UnpromptedDecisionPayload $input): UnpromptedDecisionPayload
    {
        if (!in_array($input->kind, ['idle', 'greeting', 'core_comment'], true) || $input->skipReason !== null) {
            return $input;
        }
        $ledger = $this->store->read();
        $id = $ledger['current'] ?? null;
        $row = $ledger['members'][$id] ?? null;
        if (!$row || $ledger['p'] !== $input->playthroughId || $row['mode'] !== 0
            || str_starts_with($row['rid'], 'FF')) {
            return $input;
        }
        $ids = array_column($input->candidates, 'characterId');
        $status = Encounter::status($row['state'], time());
        if (!$status || !$status['active'] || $status['pending'] < 1
            || ($id !== $input->speakerCharacterId && !in_array($id, $ids, true)) || $this->store->resolve($row['rid']) !== $id) {
            return $input;
        }
        $keep = array_values(array_diff($ids, [$id]));
        return $keep ? $input->withCandidates($keep) : $input->skip('awaiting_reaction');
    }
}
