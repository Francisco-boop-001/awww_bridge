<?php
declare(strict_types=1);

namespace Awww\Estrus;

use Chim\Managers\PluginManager\Api\{PluginContext, PluginRoute};
use Chim\Managers\PluginManager\Api\Payload\{ApiResponse, ContextSectionsPayload, ReplyCheckedPayload, ResponseSchemaPayload};

/** Perception comes only from the game. A party list suggests actors to observe, never witnesses. */
final class Field
{
    public readonly Promises $promises;
    private ?array $focus = null; // Request-local. The schema hook does not carry a speaker.
    private const NO = ['ok'=>0];
    private const OK = ['ok'=>1];

    public function __construct(private readonly PluginContext $host, private readonly Storage $store)
    {
        $this->promises = new Promises($host, $store);
    }

    public static function sync(array &$ledger): void
    {
        $ledger['field'] = array_intersect_key($ledger['field'] ?? [], $ledger['members']);
        foreach ($ledger['members'] as $id=>$row) {
            $state = $row['state'];
            $expires = $row['mode'] === 0 ? 0 : ($state['recall_until'] ?? $state['aftermath_until']);
            if (!empty($row['forgotten']) || $row['mode'] === 3 ||
                ($row['mode'] !== 0 && ($expires <= $state['ended_at'] || $expires <= time()))) {
                unset($ledger['field'][$id]);
                continue;
            }
            $previous = $ledger['field'][$id] ?? [];
            if (($previous['run'] ?? null) !== $row['run'] || $previous['rid'] !== $row['rid']) {
                $ledger['field'][$id] = ['rid'=>$row['rid'], 'run'=>$row['run'], 'choice'=>'quiet', 'seen'=>[]];
            }
            $ledger['field'][$id]['expires'] = $expires;
        }
    }

    public function route(PluginRoute $route): ApiResponse
    {
        if (!$route->fromGame()) {
            return new ApiResponse(403, self::NO);
        }
        $body = strlen($route->body) <= 512 ? $route->json() : null;
        $keys = match ($body['op'] ?? null) {
            'watch','space','stayed','distance' => [],
            'seen','saw_stop' => ['observer'],
            'begin','left','return' => ['cell'],
            'displayed' => ['cell','grant'],
            'share' => ['cell','grant','observer'],
            default => null,
        };
        if ($keys === null || count($body) !== 3 + count($keys)
            || array_diff([...$keys,'ref','run','op'],array_keys($body)) || !is_int($body['ref'])
            || !is_int($body['run']) || $body['run'] < 1) {
            return new ApiResponse(200, self::NO);
        }
        $result = $this->store->edit(function (array &$ledger) use ($body,$route) {
            $id = $ledger['current'];
            $row = $ledger['members'][$id] ?? null;
            if (!$row || !isset($ledger['field'][$id]) || !Storage::matches($ledger, $route->game)
                || $row['ref'] !== $body['ref'] || $row['run'] !== $body['run']
                || $this->store->resolve($row['rid']) !== $id
                || Encounter::context($row['state'], time(), $this->host->setting('aftermath')) === null) {
                return self::NO;
            }
            $fact =& $ledger['field'][$id];
            if ($fact['rid'] !== $row['rid'] || $fact['run'] !== $row['run']) {
                return self::NO;
            }
            return $this->observe($fact, $body, $id, $row['mode'] === 0, $row['state']['ended_at']);
        });
        return new ApiResponse(200, $result ?? self::NO);
    }

    private function observe(array &$fact, array $b, int $subject, bool $active, int $ended): array
    {
        $op = $b['op'];
        $now = time();
        if ($op === 'begin') {
            if (!$active || !is_int($b['cell']) || $b['cell'] < -2147483648 || $b['cell'] > 2147483647
                || (isset($fact['cell']) && $fact['cell'] !== $b['cell'])) {
                return self::NO;
            }
            if (!isset($fact['cell'])) {
                $fact['cell'] = $b['cell'];
                $fact['seconds'] = $this->host->setting('sample_seconds');
                $fact['candidates'] = [];
                foreach ($this->store->party() as $hint) {
                    $rid = strtoupper($hint['rid'] ?? '');
                    if (($hint['characterId'] ?? null) === $subject || !preg_match('/\A[0-9A-F]{8}\z/',$rid)
                        || str_starts_with($rid,'FF')) {
                        continue;
                    }
                    $ref = Storage::signed($rid);
                    if ($this->store->placed($ref) === ($hint['characterId'] ?? -1)) {
                        $fact['candidates'][$hint['characterId']] = $ref;
                    }
                    if (count($fact['candidates']) >= 6) {
                        break;
                    }
                }
            }
            $answer = self::OK + ['seconds'=>$fact['seconds']];
            foreach (array_pad(array_values($fact['candidates']),6,0) as $slot=>$ref) {
                $answer['w'.$slot] = $ref;
            }
            return $answer;
        }
        if (!isset($fact['cell'])) {
            return self::NO;
        }
        if ($op === 'watch' || $op === 'space') {
            if (!$active || isset($fact['signal'])) {
                return self::NO;
            }
            $fact['signal'] = $op;
            $fact['signalAt'] = $now;
            return self::OK;
        }
        if ($op === 'stayed' || $op === 'distance') {
            $age = $now - ($fact['signalAt'] ?? 0);
            if (!$active || isset($fact['follow']) || ($fact['signal'] ?? '') !== ($op === 'stayed' ? 'watch' : 'space')
                || $age < max(1,$fact['seconds']-1) || $age > $fact['seconds']+5) {
                return self::NO;
            }
            $fact['follow'] = $op;
            return self::OK;
        }
        if (in_array($op, ['seen','saw_stop','share'], true)) {
            $observer = is_int($b['observer']) ? $this->store->placed($b['observer']) : null;
            if (!$observer || ($fact['candidates'][$observer] ?? null) !== $b['observer']) {
                return self::NO;
            }
            if ($op === 'seen') {
                if (!$active) {
                    return self::NO;
                }
                $fact['seen'][$observer] ??= ['at'=>$now, 'ref'=>$b['observer']];
                return self::OK;
            }
            if (!isset($fact['seen'][$observer])) {
                return self::NO;
            }
            if ($op === 'saw_stop') {
                if (!$active && $now > $ended + 5) {
                    return self::NO;
                }
                $fact['seen'][$observer]['stop'] ??= $now;
                return self::OK;
            }
        }
        // The game keeps the measured start position. A matching cell alone grants nothing.
        if ($active || !$fact['cell'] || ($b['cell'] ?? null) !== $fact['cell'] || $fact['expires'] <= $now) {
            return self::NO;
        }
        if ($op === 'left' && empty($fact['displayed'])) {
            $fact['away'] = true;
            unset($fact['grant']);
            return self::OK;
        }
        if ($op === 'return' && !empty($fact['away'])) {
            unset($fact['away']);
            $fact['grant'] = bin2hex(random_bytes(8));
            $fact['until'] = $now + 40;
            return self::OK + ['grant'=>$fact['grant']];
        }
        if (!isset($fact['grant']) || $fact['grant'] !== ($b['grant'] ?? '') || $fact['until'] < $now) {
            return self::NO;
        }
        if ($op === 'displayed' && empty($fact['displayed'])) {
            $fact['displayed'] = $now;
            $fact['until'] = $now + 10;
            return self::OK;
        }
        if ($op === 'share' && isset($fact['displayed']) && !isset($fact['seen'][$observer]['shared'])) {
            $fact['seen'][$observer]['shared'] = $now;
            return self::OK;
        }
        return self::NO;
    }

    public function forget(PluginRoute $route): ApiResponse
    {
        if (!$route->fromGame() || strlen($route->body)>128 || $route->json() !== ['confirm'=>'forget']) {
            return new ApiResponse(403,self::NO);
        }
        $done = $this->store->edit(function (array &$ledger) use ($route) {
            if (!Storage::matches($ledger, $route->game)) {
                return false;
            }
            foreach ($ledger['members'] as &$row) {
                unset($row['dialogue']);
                $row['forgotten'] = true;
                Encounter::restrictRecall($row['state'], 0);
            }
            unset($ledger['field']);
            $this->promises->forget($ledger);
            return true;
        });
        return new ApiResponse(200,$done ? self::OK : self::NO);
    }

    public function reset(): void
    {
        $this->focus = null;
    }

    public function focus(array $in, string $rid, string $chain): void
    {
        if (str_starts_with($rid, 'FF') || ($in['routing']['target_mode'] ?? '') !== 'direct'
            || ($in['dialogue']['speaker']['rid'] ?? $in['dialogue']['speaker_rid'] ?? '') !== '00000014'
            || ($in['dialogue']['speaker_rid'] ?? '00000014') !== '00000014'
            || !in_array($in['dialogue']['input_mode'] ?? null,['standard','voice'],true)) {
            return;
        }
        $id = $this->store->resolve($rid);
        if (!$id) {
            return;
        }
        $this->focus = ['playthrough_id'=>$in['playthrough_id'] ?? null, 'session_id'=>$in['session_id'] ?? null,
            'chain'=>$chain, 'decision'=>bin2hex(random_bytes(16)), 'id'=>$id, 'rid'=>$rid,
            'until'=>microtime(true)+3, 'used'=>false, 'schema'=>false];
    }

    private function eligible(array $ledger, array $target): bool
    {
        $id = $target['id'];
        $fact = $ledger['field'][$id] ?? null;
        $row = $ledger['members'][$id] ?? null;
        return $row && $fact && $fact['rid'] === $target['rid'] && $fact['run'] === $row['run']
            && $fact['expires'] > time() && $row['rid'] === $target['rid'] && Storage::matches($ledger, $target)
            && $this->store->resolve($target['rid']) === $id
            && Encounter::context($row['state'],time(),$this->host->setting('aftermath')) !== null;
    }

    public function schema(ResponseSchemaPayload $schema): ResponseSchemaPayload
    {
        $target = $this->focus;
        if (!$target || $target['used'] || $target['schema'] || $target['until'] < microtime(true)
            || isset($schema->fields['awww_next'])) {
            return $schema;
        }
        $ledger = $this->store->read();
        if (!$ledger || !$this->eligible($ledger, $target)
            || !$this->store->directReply(null,$ledger,$target['chain'],$target['rid'],$target['id'])) {
            return $schema;
        }
        $this->focus['schema'] = true;
        $this->focus['run'] = $ledger['field'][$target['id']]['run'];
        return $schema->withField('awww_next', 'Only with your own recent release in context, choose what you want now. Use quiet to change the subject, check_exit to suggest checking the way out, or talk_later for a private check-in. A preference makes no agreement. Omit otherwise.');
    }

    public function checked(ReplyCheckedPayload $reply): ReplyCheckedPayload
    {
        $target = $this->focus;
        if (!$target || !$target['schema'] ||
            !in_array('awww_next', $reply->fieldNames, true)) {
            return $reply;
        }
        $this->reset();
        $value = $reply->field('awww_next');
        $choice = in_array($value,['check_exit','talk_later'],true) ? $value : 'quiet';
        if (!$target['used'] || $target['id'] !== $reply->npcCharacterId || $target['until'] < microtime(true)) {
            return $reply->withField('awww_next', null);
        }
        $saved = $this->store->edit(function (array &$ledger) use ($target,$choice,$reply) {
            $id = $target['id'];
            if (!$this->eligible($ledger,$target) || !$this->store->directReply($reply->requestId, $ledger, $target['chain'], $target['rid'], $id)
                || $ledger['field'][$id]['run'] !== $target['run']
                || ($ledger['field'][$id]['decision'] ?? null) !== $target['decision']) {
                return false;
            }
            $ledger['field'][$id]['choice'] = $choice;
            unset($ledger['field'][$id]['decision']);
            return true;
        });
        return $reply->withField('awww_next', $saved ? $choice : null);
    }

    /** Called only after the ordinary direct grant, including the live proof for an FF subject. */
    public function subject(array &$ledger, int $id, string $chain): string
    {
        $row = $ledger['members'][$id];
        $fact = $ledger['field'][$id] ?? null;
        if (!$fact || $fact['rid'] !== $row['rid'] || $fact['run'] !== $row['run']) {
            return '';
        }
        $extra = match ($fact['signal'] ?? '') {
            'watch' => ' The player signalled an intention to keep watch.',
            'space' => ' The player signalled an intention to give you space.',
            default => '',
        };
        if ($extra !== '') {
            $extra .= match ($fact['follow'] ?? '') {
                'stayed' => ' When you looked again, the player was still in sight nearby. You did not see what happened in between.',
                'distance' => ' You saw the player step back.',
                default => ' You saw the signal only. You cannot tell what happened next or why.',
            };
        }
        if (!empty($fact['displayed'])) {
            $extra .= ' You revisited the same part of the room together. Be cautious. You cannot identify an exact hazard or a safe route.';
        }
        if ($row['mode'] !== 0) {
            $extra .= match ($fact['choice']) {
                'check_exit' => ' You wanted to check the way out. You can change your mind.',
                'talk_later' => ' You wanted a private check-in later. Leave the details for privacy.',
                default => ' You may prefer silence, a practical question about the way out or a private check-in later. You owe no explanation.',
            };
            $extra .= ' If others might hear, keep any reply practical and leave private details out. No promise or public disclosure follows from a preference.';
        }
        $target = $this->focus;
        if (!$target || $target['chain'] !== $chain || $target['id'] !== $id || $target['rid'] !== $row['rid']
            || $target['used'] || $target['until'] < microtime(true) || !Storage::matches($ledger,$target)) {
            return $extra;
        }
        $this->focus['used'] = true;
        if ($target['schema'] && $target['run'] === $row['run'] && $row['mode'] !== 0) {
            $this->focus['until'] = microtime(true)+90;
            $ledger['field'][$id]['decision'] = $target['decision'];
        }
        if ($row['mode'] === 0 && isset($ledger['practice']) && $this->store->placed($row['ref']) === $id) {
            $extra .= ' '.(Rehearsal::vantage($ledger, $id, $row['ref']) ?? '');
        }
        return rtrim($extra.' '.$this->promises->direct($ledger,$id,$row['rid']));
    }

    /** The observer has no entitlement to the subject's private block, regardless of names or proximity now. */
    public function secondary(ContextSectionsPayload $payload): ContextSectionsPayload
    {
        $t = $this->focus;
        if (!$t || $t['used'] || $t['id'] !== $payload->npcCharacterId || $t['chain'] !== $payload->chainId
            || $t['playthrough_id'] !== $payload->playthroughId || microtime(true) > $t['until']) {
            return $payload;
        }
        $this->reset();
        $text = $this->store->edit(function (array &$ledger) use ($t) {
            $id = $t['id'];
            $ref = Storage::signed($t['rid']);
            if (!Storage::matches($ledger,$t) || $this->store->placed($ref) !== $id
                || !$this->store->directReply(null,$ledger,$t['chain'],$t['rid'],$id)) {
                return '';
            }
            $lines = [];
            // JSONB key order is unrelated to the order in which these encounters occurred.
            $facts = $ledger['field'] ?? [];
            uasort($facts,static fn($a,$b) => $b['run'] <=> $a['run']);
            foreach ($facts as $owner=>$fact) {
                $w = $fact['seen'][$id] ?? null;
                $row = $ledger['members'][$owner] ?? null;
                if (!$w || $w['ref'] !== $ref || !$row || $row['rid'] !== $fact['rid'] || $row['run'] !== $fact['run']
                    || $this->store->resolve($row['rid']) !== $owner
                    || Encounter::context($row['state'],time(),$this->host->setting('aftermath')) === null) {
                    continue;
                }
                $object = match (true) {
                    str_starts_with($row['state']['set'],'machine') => 'a mechanism holding someone',
                    str_starts_with($row['state']['set'],'tentacle') => 'someone caught in tentacles',
                    default => 'someone in distress',
                };
                $lines[] = "You saw $object." . (isset($w['stop']) ? ' You also saw when the restraint stopped.' : ' You did not witness an outcome.')
                    . (isset($w['shared']) ? ' Later you saw the player signal caution in that same area.' : '')
                    . ' You cannot tell what caused it, what anyone felt or whether the way is now safe. Keep any advice practical.';
                break;
            }
            $lines[] = $this->promises->direct($ledger,$id,$t['rid']);
            return trim(implode(' ',$lines));
        });
        return !$text ? $payload : $payload->withPluginSection('awww_field',[$text]);
    }
}
