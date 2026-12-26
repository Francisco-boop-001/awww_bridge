<?php
declare(strict_types=1);

namespace Awww\Estrus;

use Chim\Managers\PluginManager\Api\{ActionArgument, ActionCall, ActionContract, ActionOutcome, ActionProvider,
    Hooks, PluginContext, PluginRegistrar, PluginRoute, TurnKind};
use Chim\Managers\PluginManager\Api\Payload\{ApiResponse, ContextSectionsPayload, DialogueRequestPayload, NpcPlanFinishedEvent};

/** One voluntary same-load exercise. No NPC names, lines, raw failure messages or encounter details enter the plan. */
final class Rehearsal implements ActionProvider
{
    private const REFUSE = ['accepted'=>0];
    private const ROLES = ['offer','revise','withdraw','teach','demonstrate'];
    private readonly RehearsalWalk $walks;
    // One direct player turn, held by this request's provider. Never trust action arguments to select an actor.
    private ?array $direct = null;
    private ?array $invitation = null;

    public function __construct(private readonly PluginContext $host, private readonly Storage $store, ?RehearsalWalk $walks = null)
    {
        $this->walks = $walks ?? new RehearsalWalk($host);
    }

    public function register(PluginRegistrar $registrar): void
    {
        $registrar->route('POST', 'practice', $this->practice(...));
        $registrar->filter(Hooks::DIALOGUE_REQUEST_RECEIVED, $this->request(...), 950);
        $registrar->promptSection('awww_rendezvous', $this->lines(...), 'character', 110, [TurnKind::PLAYER]);
        $registrar->action($this);
        $registrar->on(Hooks::NPC_PLAN_FINISHED, $this->finished(...));
    }

    public function name(): string { return 'Rendezvous'; }

    public function declaration(): ActionContract
    {
        return ActionContract::server($this->name(), [new ActionArgument('choice', 'enum', true,
            'Use only an available choice. Propose a trial, revise the spot, withdraw, teach the route or volunteer to demonstrate it.',
            self::ROLES)]);
    }

    private static function placedForm(mixed $value): bool
    {
        return is_int($value) && $value >= -2147483648 && $value <= 2147483647 && $value !== 0
            && $value !== 0x14 && ($value & 0xff000000) !== 0xff000000;
    }

    public function request(DialogueRequestPayload $request): DialogueRequestPayload
    {
        $this->direct = $this->invitation = null;
        $in = $request->input;
        $routing = $in['routing'] ?? [];
        $typed = $routing['listener'] ?? null;
        $rid = $typed['rid'] ?? $routing['listener_rid'] ?? null;
        $chain = $in['chain_id'] ?? null;
        $player = $in['dialogue']['speaker'] ?? null;
        // A typed or spoken player line can open a Rechat. The following NPC replies are different turn kinds.
        if ($request->skipReason !== null || ($routing['target_mode'] ?? '') !== 'direct'
            || ($player['rid'] ?? $in['dialogue']['speaker_rid'] ?? null) !== '00000014'
            || ($player !== null && ($player['reference_type'] ?? null) !== 'actor')
            || ($in['dialogue']['speaker_rid'] ?? '00000014') !== '00000014'
            || !in_array($in['dialogue']['input_mode'] ?? null, ['standard','voice'], true)
            || !is_string($chain) || $chain === '' || strlen($chain) > 128
            || !is_string($rid) || !preg_match('/\A[0-9a-f]{8}\z/i', $rid)
            || ($typed !== null && ($typed['reference_type'] ?? null) !== 'actor')
            || ($routing['listener_rid'] ?? $rid) !== $rid || !isset($in['playthrough_id'],$in['session_id'])) {
            return $request;
        }
        $ref = Storage::signed($rid);
        if (self::placedForm($ref)) {
            $this->direct = ['p'=>$in['playthrough_id'],'s'=>$in['session_id'],'chain'=>$chain,'ref'=>$ref,'until'=>time()+90];
        }
        return $request;
    }

    private function actorTurn(ContextSectionsPayload $context): ?array
    {
        $turn = $this->direct;
        $id = $context->npcCharacterId;
        if ($turn === null || $turn['until'] <= time() || $context->turnKind() !== TurnKind::PLAYER
            || $context->chainId !== $turn['chain'] || $turn['p'] !== $context->playthroughId
            || $id === null || !$this->store->current($turn) || $this->store->placed($turn['ref']) !== $id
            || !$this->store->directReply(null,$turn,$turn['chain'],sprintf('%08X',$turn['ref'] & 0xffffffff),$id)) {
            return null;
        }
        return $turn + ['id'=>$id];
    }

    private static function busy(array $ledger): bool
    {
        $entry = $ledger['members'][$ledger['current'] ?? 0] ?? null;
        return ($entry['mode'] ?? -1) === 0 && Encounter::status($entry['state'],time()) !== null;
    }

    private static function plan(array $ledger): ?array
    {
        $plan = $ledger['practice']['plan'] ?? null;
        return ($plan['until'] ?? 0) > time() ? $plan : null;
    }

    private static function owns(?array $who, int $id, int $ref): bool
    {
        return ($who['id'] ?? null) === $id && $who['ref'] === $ref;
    }

    private function present(array $plan): bool
    {
        foreach ([$plan['teacher'], $plan['learner'] ?? null] as $who) {
            if ($who && $this->store->placed($who['ref']) !== $who['id']) {
                return false;
            }
        }
        return true;
    }

    private function choices(?array $plan, array $who): array
    {
        if ($plan === null) {
            return ['offer'];
        }
        if (!$this->present($plan)) {
            return [];
        }
        if (self::owns($plan['teacher'], $who['id'], $who['ref'])) {
            if (isset($plan['walk']) && $plan['expires'] > time()) {
                return ['withdraw'];
            }
            return $plan['state'] === 'confirmed' ? ['revise','teach','withdraw'] : ['revise','withdraw'];
        }
        if (self::owns($plan['learner'] ?? null,$who['id'],$who['ref'])) {
            return ['withdraw'];
        }
        return $plan['state'] === 'teach' && $plan['teacher']['id'] !== $who['id']
            && $plan['teacher']['ref'] !== $who['ref'] ? ['demonstrate'] : [];
    }

    public function description(ContextSectionsPayload $context): ?string
    {
        $this->invitation = null;
        $who = $this->actorTurn($context);
        if (!$who) {
            return null;
        }
        $ledger = $this->store->read() ?? [];
        $plan = self::plan($ledger);
        $choices = $this->choices($plan,$who);
        if (!$choices || self::busy($ledger) || !$this->store->current($who)) {
            return null;
        }
        $this->invitation = $who + ['choices'=>$choices, 'base'=>$plan['key'] ?? ''];
        return 'Only if willing and discussing a fallback lookout. Available choices: ' . implode(', ', $choices)
            . '. Offer one walk to a landmark the player will mark. Revise replaces the spot. Teach only the route. '
            . 'Demonstrate means you volunteer to try it. Withdraw ends the exercise. Never claim success from a proposal.';
    }

    public function execute(ActionCall $call): ActionOutcome
    {
        $turn = $this->invitation;
        $this->invitation = null;
        $choice = $call->arguments['choice'] ?? null;
        if (!$turn || $turn['until'] <= time() || !in_array($choice, $turn['choices'], true)) {
            return ActionOutcome::accepted();
        }
        if (!$this->store->directReply($call->reply->requestId,$turn,$turn['chain'],sprintf('%08X',$turn['ref'] & 0xffffffff),$turn['id'])) {
            return ActionOutcome::accepted();
        }
        $data = $this->store->edit(function (array &$ledger) use ($turn,$choice) {
            $plan = self::plan($ledger);
            if (!$this->store->current($turn) || self::busy($ledger) || ($plan['key'] ?? '') !== $turn['base']
                || $this->store->placed($turn['ref']) !== $turn['id'] || !in_array($choice,$this->choices($plan,$turn),true)) {
                return null;
            }
            $ticket = bin2hex(random_bytes(16));
            $ledger['practice']['offer'] = ['ticket'=>$ticket, 'choice'=>$choice, 'id'=>$turn['id'],
                'ref'=>$turn['ref'], 'base'=>$turn['base'], 'until'=>time()+50];
            // Outcome integers are limited to one million. These IDs are signed Papyrus Ints encoded as decimal strings.
            return ['drill_key'=>$ticket, 'drill_ref'=>(string)$turn['ref'],
                'drill_guide'=>(string)($plan['teacher']['ref'] ?? $turn['ref']),
                'drill_spot'=>(string)($plan['spot'] ?? 0)];
        });
        return ActionOutcome::accepted(data:$data ?? []);
    }

    /** Evidence of a previous test only. Never infer present sight, location, a rescue or another person's intent. */
    public static function vantage(array $ledger, int $id, int $ref): ?string
    {
        $p = self::plan($ledger);
        if (!$p || $p['proof'] < 1 || isset($p['walk'])) {
            return null;
        }
        if (self::owns($p['teacher'],$id,$ref)) {
            return $p['proof'] === 1
                ? 'You tested a fallback point and could see the player there once. Its usefulness now is unknown.'
                : 'You could see the player from your fallback point on two separate visits. Do not assume it is still clear or nearby.';
        }
        return $p['state'] === 'learned' && self::owns($p['learner'] ?? null,$id,$ref)
            ? 'You demonstrated the route yourself and saw the player from the tested spot. You learned only that tactic.' : null;
    }

    public function lines(ContextSectionsPayload $context): array
    {
        $who = $this->actorTurn($context);
        if (!$who) {
            return [];
        }
        $ledger = $this->store->read() ?? [];
        $p = self::plan($ledger);
        if (!$p || self::busy($ledger) || !$this->present($p) || !$this->store->current($who)) {
            return [];
        }
        $teacher = self::owns($p['teacher'],$who['id'],$who['ref']);
        $learner = self::owns($p['learner'] ?? null,$who['id'],$who['ref']);
        if (!$teacher && !$learner) {
            return [];
        }
        $past = self::vantage($ledger,$who['id'],$who['ref']);
        $state = isset($p['walk']) && $p['expires'] <= time() ? 'unknown' : $p['state'];
        $note = match ($state) {
            'mark' => 'You agreed to try a lookout. The player still needs to mark a landmark.',
            'changed' => 'The landmark changed. Agree on a new trial before recommending this spot.',
            'confirm','dispatch','walking','inspect' => 'The practice is pending. Its result is unknown.',
            'left' => 'You left the practice area together. A return could test the route again.',
            'back' => 'You returned together. Invite the player to mark the same landmark again for a fresh test.',
            'blind' => $teacher && isset($p['learner']) ? 'The learner reached the spot. Do not assume what they could see.'
                : 'You reached the point but could not keep the player in sight. You may propose a different spot.',
            'confirmed' => 'You may offer to teach a willing companion the tactic on this quiet return.',
            'teach' => 'You offered to teach the tactic. Wait for another willing companion.',
            'demo' => 'The learner volunteered. The player can mark the same point for a demonstration.',
            'learned' => $teacher ? 'You saw a companion demonstrate the tactic.' : null,
            'unknown','busy','held','blocked' => 'The last attempt did not establish a usable lookout. You can revise or withdraw.',
            default => null,
        };
        return array_values(array_filter([$past,$note]));
    }

    public function practice(PluginRoute $route): ApiResponse
    {
        if (!$route->fromGame()) {
            return new ApiResponse(403,self::REFUSE);
        }
        $b = strlen($route->body) <= 512 ? $route->json() : null;
        if (!is_string($b['op'] ?? null) || !self::placedForm($b['ref'] ?? null)) {
            return new ApiResponse(200,self::REFUSE);
        }
        $b['op'] = strtolower($b['op']);
        $result = $this->store->edit(function (array &$ledger) use ($b,$route) {
            if (!Storage::matches($ledger,$route->game)) {
                return null;
            }
            if ($b['op'] === 'accept' || $b['op'] === 'decline') {
                return $this->takeOffer($ledger,$b);
            }
            $offer = $ledger['practice']['offer'] ?? null;
            if ($b['op'] === 'cancel' && $offer && $offer['ticket'] === ($b['key'] ?? null) && $offer['ref'] === $b['ref']) {
                unset($ledger['practice']['offer']);
                return ['state'=>'clear'];
            }
            $p = $ledger['practice']['plan'] ?? null;
            if (!$p || $p['key'] !== ($b['key'] ?? null)
                || !in_array($b['ref'],[$p['teacher']['ref'],$p['learner']['ref'] ?? null],true)) {
                return null;
            }
            if ($b['op'] === 'cancel') {
                unset($ledger['practice']);
                return ['state'=>'clear','stop'=>$p['script'] ?? null];
            }
            if ($b['op'] === 'abort' && isset($p['walk']) && $p['walk'] === ($b['walk'] ?? null)) {
                return self::end($ledger['practice']['plan'],'unknown');
            }
            if ($p['until'] <= time() || !$this->present($p) || self::busy($ledger)) {
                unset($ledger['practice']);
                return ['state'=>'clear','stop'=>$p['script'] ?? null];
            }
            if (($p['learner']['ref'] ?? $p['teacher']['ref']) !== $b['ref'] || !self::placedForm($b['cell'] ?? null)
                || !self::placedForm($b['spot'] ?? null) || in_array($b['spot'],[$b['ref'],$b['cell'],$p['teacher']['ref']],true)) {
                return null;
            }
            $answer = $this->advance($ledger['practice']['plan'],$b,$ledger['p']);
            if ($answer) {
                unset($ledger['practice']['offer']);
            }
            return $answer;
        });
        if (!$result) {
            return new ApiResponse(200,self::REFUSE);
        }
        if (($result['state'] ?? '') === 'dispatch') {
            $result = $this->dispatch($route,$b);
        }
        if (isset($result['stop'])) {
            $this->walks->stop($result['stop']);
        }
        unset($result['stop']);
        return new ApiResponse(200,$result ? ['accepted'=>1] + $result : self::REFUSE);
    }

    private function takeOffer(array &$ledger, array $b): ?array
    {
        $offer = $ledger['practice']['offer'] ?? null;
        $old = self::plan($ledger);
        if (!$offer || ($b['ticket'] ?? null) !== $offer['ticket'] || $b['ref'] !== $offer['ref']
            || $offer['until'] <= time() || $offer['base'] !== ($old['key'] ?? '')) {
            return null;
        }
        unset($ledger['practice']['offer']);
        if ($b['op'] === 'decline') {
            return ['state'=>'declined'];
        }
        $choice = $offer['choice'];
        if (!self::placedForm($b['cell'] ?? null) || $this->store->placed($b['ref']) !== $offer['id']
            || !in_array($choice,$this->choices($old,$offer),true)) {
            return null;
        }
        if ($choice === 'withdraw') {
            unset($ledger['practice']);
            return ['state'=>'clear','key'=>'','stop'=>$old['script'] ?? null];
        }
        if (self::busy($ledger)) {
            return null;
        }
        $who = ['id'=>$offer['id'],'ref'=>$b['ref']];
        if ($choice === 'offer' || $choice === 'revise') {
            $plan = ['teacher'=>$who,'cell'=>$b['cell'],'spot'=>0,'proof'=>0,'state'=>'mark','until'=>time()+1800];
        } else {
            if (!$old || $b['cell'] !== $old['cell']) {
                return null;
            }
            $plan = $old;
            $plan['state'] = 'teach';
            if ($choice === 'demonstrate') {
                $plan['learner'] = $who;
                $plan['state'] = 'demo';
            }
        }
        $plan['key'] = $offer['ticket'];
        $ledger['practice']['plan'] = $plan;
        return ['state'=>$plan['state'],'key'=>$plan['key'],'spot'=>$plan['spot'],'stop'=>$old['script'] ?? null];
    }

    private function advance(array &$p, array $b, string $playthrough): ?array
    {
        $op = $b['op'];
        if ($p['spot'] && $p['spot'] !== $b['spot']) {
            return null;
        }
        if ($op === 'left' && in_array($p['state'],['proven','confirmed'],true) && $b['cell'] !== $p['cell']) {
            return ['state'=>$p['state']='left'];
        }
        if ($b['cell'] !== $p['cell']) {
            return null;
        }
        if ($op === 'changed' && $p['spot'] && !isset($p['walk']) && $p['proof'] > 0) {
            $p['proof'] = 0;
            return ['state'=>$p['state']='changed'];
        }
        if ($op === 'back' && $p['state'] === 'left') {
            return ['state'=>$p['state']='back'];
        }
        if ($op === 'mark' && in_array($p['state'],['mark','back','demo'],true)) {
            $p['spot'] = $b['spot'];
            $p['walk'] = bin2hex(random_bytes(16));
            $p['expires'] = time()+42;
            $p['state'] = 'confirm';
            return ['state'=>'confirm','walk'=>$p['walk']];
        }
        if (!isset($p['walk']) || $p['walk'] !== ($b['walk'] ?? null)) {
            return null;
        }
        if ($p['expires'] <= time()) {
            return self::end($p,'unknown');
        }
        if ($op === 'go' && $p['state'] === 'confirm') {
            // Variable actors are not in the script's claimed NPC list. Also block plans with an unresolved walker.
            $actor = $p['learner']['id'] ?? $p['teacher']['id'];
            $conflict = $this->host->database()->fetchOne(
                "SELECT 1 AS busy FROM core_npc_plan WHERE playthrough_id = ? AND (status = 'active' OR release IS NOT NULL)"
                . " AND (character_id = ? OR ? = ANY(actors) OR (kind = 'script' AND program::text ~ '\"actor\"\\s*:\\s*\\{\\s*\"var\"')) LIMIT 1",
                [$playthrough,$actor,$actor]);
            if ($conflict) {
                return self::end($p,'busy');
            }
            $p['expires'] = time()+60;
            return ['state'=>$p['state']='dispatch'];
        }
        if ($op === 'poll' && $p['state'] === 'walking') {
            if (!isset($p['result'])) {
                return ['state'=>'walking'];
            }
            if ($p['result'] !== 'completed') {
                return self::end($p,$p['result']);
            }
            $p['expires'] = time()+10;
            return ['state'=>$p['state']='inspect'];
        }
        if ($op !== 'sample' || $p['state'] !== 'inspect'
            || ($b['n'] ?? null) !== (isset($p['first']) ? 2 : 1)
            || !in_array($b['near'] ?? null,[0,1],true) || !in_array($b['visible'] ?? null,[0,1],true)) {
            return null;
        }
        if (!$b['near']) {
            return self::end($p,'unknown');
        }
        if (!isset($p['first'])) {
            $p['first'] = ['at'=>microtime(true),'visible'=>$b['visible']];
            return ['state'=>'again'];
        }
        if (microtime(true) - $p['first']['at'] < 0.75) {
            return null;
        }
        if (!$b['visible'] || !$p['first']['visible']) {
            return self::end($p,'blind');
        }
        if (isset($p['learner'])) {
            return self::end($p,'learned');
        }
        $p['proof'] = min(2,$p['proof']+1);
        return self::end($p,$p['proof'] === 2 ? 'confirmed' : 'proven');
    }

    /** Reserve before launch and bind the returned ID afterwards. A withdrawal in the gap wins. */
    private function dispatch(PluginRoute $route, array $b): array
    {
        $script = null;
        try {
            $script = $this->walks->start($b['ref'],$b['spot'],$b['walk']);
        } catch (\InvalidArgumentException) {
            // The runner can still decline, e.g. when the last free script slot was taken.
        }
        $bound = false;
        try {
            $result = $this->store->edit(function (array &$ledger) use ($route,$b,$script) {
                $p = self::plan($ledger);
                if (!Storage::matches($ledger,$route->game) || !$p || $p['state'] !== 'dispatch'
                    || $p['key'] !== $b['key'] || $p['walk'] !== $b['walk']) {
                    return null;
                }
                if (!$script || self::busy($ledger) || !$this->present($p) || $p['expires'] <= time()) {
                    return self::end($ledger['practice']['plan'],'unknown');
                }
                $ledger['practice']['plan']['script'] = $script;
                $ledger['practice']['plan']['state'] = 'walking';
                return ['state'=>'walking'];
            });
            $bound = ($result['state'] ?? '') === 'walking';
            return $result ?? [];
        } finally {
            if (!$bound && $script !== null) {
                $this->walks->stop($script);
            }
        }
    }

    public function finished(NpcPlanFinishedEvent $event): void
    {
        if ($event->kind !== 'script' || $event->origin !== 'plugin:awww-estrus' || $event->characterId !== null) {
            return;
        }
        $this->store->edit(function (array &$ledger) use ($event) {
            $p = self::plan($ledger);
            if (!$p || $ledger['p'] !== $event->playthroughId || ($p['script'] ?? null) !== $event->planId
                || !in_array($p['state'],['walking','inspect'],true) || $p['expires'] <= time() || !$this->present($p)) {
                return;
            }
            $result = match (true) {
                $event->status === 'completed' => 'completed',
                $event->status !== 'failed' => 'unknown',
                str_contains($event->reason ?? '','player_order_held') => 'held',
                default => 'blocked',
            };
            if (isset($p['result']) && $p['result'] !== $result) {
                self::end($ledger['practice']['plan'],'unknown');
                return;
            }
            $ledger['practice']['plan']['result'] = $result;
        });
    }

    private static function end(array &$p, string $state): array
    {
        $stop = !isset($p['result']) ? ($p['script'] ?? null) : null;
        unset($p['walk'],$p['script'],$p['expires'],$p['result'],$p['first']);
        if (!isset($p['learner']) && !in_array($state,['proven','confirmed'],true)) {
            $p['proof'] = 0;
        }
        $p['state'] = $state;
        return ['state'=>$state,'stop'=>$stop];
    }
}
