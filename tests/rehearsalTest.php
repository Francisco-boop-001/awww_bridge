<?php
declare(strict_types=1);

use Awww\Estrus\{Rehearsal, RehearsalWalk, Storage};
use Chim\Managers\PluginManager\Api\{PluginDatabase, PluginContext, PluginRoute, TurnKind};
use Chim\Managers\PluginManager\Api\Payload\{ContextSectionsPayload, DialogueReplyPayload, DialogueRequestPayload, NpcPlanFinishedEvent};
use Chim\Managers\PluginManager\PluginScripts;
use PHPUnit\Framework\TestCase;

foreach (['Storage','RehearsalWalk','Rehearsal'] as $unit) {
    require_once dirname(__DIR__) . '/awww-estrus/src/' . $unit . '.php';
}

final class RehearsalTest extends TestCase
{
    private const A = 0x13483, B = -33548236, ROOM = 0xcab, ARCH = 0xf10;
    private array $scope = ['playthrough_id'=>'p','session_id'=>'s'];
    private Storage $store;
    private RehearsalWalk $walk;
    private Rehearsal $bridge;
    private bool $occupied = false;

    protected function setUp(): void
    {
        $db = $this->createStub(PluginDatabase::class);
        $db->method('fetchOne')->willReturnCallback(function (string $sql, array $params = []) {
            if (str_contains($sql, 'core_dialogue_request')) {
                return $this->scope + ['request_id'=>'request','roots'=>1];
            }
            if (str_contains($sql, 'core_npc_plan')) {
                return $this->occupied ? ['busy'=>1] : null;
            }
            throw new LogicException('Unexpected SQL ' . $sql);
        });
        $host = $this->createStub(PluginContext::class);
        $host->method('database')->willReturn($db);
        $this->store = new class($host) extends Storage {
            public bool $locked = false;
            public array $ledger = ['p'=>'p','s'=>'s','run'=>0,'members'=>[],'current'=>null];
            public array $ids = [0x13483=>7,-33548236=>8];
            public function read(): ?array { return $this->ledger; }
            public function current(array $ledger): bool { return $ledger['p'] === $this->ledger['p'] && $ledger['s'] === $this->ledger['s']; }
            public function placed(int $ref): ?int { return $this->ids[$ref] ?? null; }
            public function edit(callable $change): mixed {
                if ($this->locked) { throw new LogicException('Nested edit'); }
                $this->locked = true;
                try { return $change($this->ledger); } finally { $this->locked = false; }
            }
        };
        $this->walk = new class($host) extends RehearsalWalk {
            public array $starts = [], $stops = [];
            public ?Closure $during = null;
            public Storage $store;
            public function start(int $ref, int $spot, string $token): string {
                if ($this->store->locked) { throw new LogicException('walk under ledger lock'); }
                $this->starts[] = [$ref,$spot,$token];
                if ($this->during) { ($this->during)(); }
                return 'run-' . count($this->starts);
            }
            public function stop(string $id): void {
                if ($this->store->locked) { throw new LogicException('stop under ledger lock'); }
                $this->stops[] = $id;
            }
        };
        $this->walk->store = $this->store;
        $this->bridge = new Rehearsal($host, $this->store, $this->walk);
    }

    private function talk(int $ref = self::A, string $kind = TurnKind::PLAYER): ContextSectionsPayload
    {
        $id = $this->store->placed($ref);
        $rid = sprintf('%08X', $ref & 0xffffffff);
        $this->bridge->request(new DialogueRequestPayload($this->scope + ['chain_id'=>'c',
            'dialogue'=>['input_mode'=>'standard','speaker_rid'=>'00000014'], 'routing'=>['target_mode'=>'direct','listener'=>['rid'=>$rid,'reference_type'=>'actor']]]));
        return new ContextSectionsPayload('p',$id,99,'c',[],'Same Name',turnKind:$kind);
    }

    private function proposal(string $choice, int $ref = self::A, string $id = 'request'): array
    {
        self::assertNotNull($this->bridge->description($this->talk($ref)));
        $contract = $this->bridge->declaration()->withOwner('awww-estrus');
        $call = $contract->bind(new DialogueReplyPayload($id, ['message'=>'Should we try?', 'action'=>'Rendezvous',
            'action_args'=>'choice=' . $choice, 'drill_key'=>'not_trusted']));
        self::assertNotNull($call);
        return $this->bridge->execute($call)->data;
    }

    private function route(string $op, array $data = []): array
    {
        return $this->bridge->practice(new PluginRoute('POST','practice',[],json_encode(['op'=>$op]+$data),[],$this->scope))->body;
    }

    private function agree(string $choice = 'offer', int $ref = self::A): array
    {
        $offer = $this->proposal($choice, $ref);
        self::assertNotSame('not_trusted', $offer['drill_key']);
        $packet = ['ticket'=>$offer['drill_key'],'ref'=>$ref,'cell'=>self::ROOM];
        $result = $this->route('accept',$packet);
        self::assertSame(1,$result['accepted']);
        self::assertSame(0,$this->route('accept',$packet)['accepted']);
        return ['key'=>$result['key'],'ref'=>$ref,'cell'=>self::ROOM,'spot'=>self::ARCH];
    }

    private function mark(array $plan): array
    {
        $mark = $this->route('mark',$plan);
        self::assertSame('confirm',$mark['state']);
        return $plan + ['walk'=>$mark['walk']];
    }

    private function finish(string $status = 'completed', string $origin = 'plugin:awww-estrus', ?string $id = null): void
    {
        $this->bridge->finished(new NpcPlanFinishedEvent('p', $id ?? 'run-' . count($this->walk->starts),
            'script', null, $status, null, $origin));
    }

    private function exercise(array $plan, int $visible = 1): string
    {
        $go = $this->mark($plan);
        self::assertSame('walking',$this->route('go',$go)['state']);
        self::assertSame(0,$this->route('go',$go)['accepted']);
        $this->finish();
        self::assertSame('inspect',$this->route('poll',$go)['state']);
        self::assertSame('again',$this->route('sample',$go+['n'=>1,'near'=>1,'visible'=>1])['state']);
        self::assertSame(0,$this->route('sample',$go+['n'=>1,'near'=>1,'visible'=>1])['accepted']);
        usleep(800_000);
        return $this->route('sample',$go+['n'=>2,'near'=>1,'visible'=>$visible])['state'];
    }

    public function testPillarAndArchHaveDifferentOutcomesAndNoStandingStillCredit(): void
    {
        $plan = $this->agree();
        self::assertSame([], $this->walk->starts);
        self::assertSame('blind',$this->exercise($plan,0));
        self::assertNull(Rehearsal::vantage($this->store->ledger,7,self::A));
        $fresh = $this->agree('revise');
        $fresh['spot']++;
        self::assertSame(0,$this->route('mark',$plan)['accepted']);
        self::assertSame('proven',$this->exercise($fresh));
        self::assertNotNull(Rehearsal::vantage($this->store->ledger,7,self::A));
        self::assertNull(Rehearsal::vantage($this->store->ledger,8,self::B));
        self::assertSame(0,$this->route('mark',$fresh)['accepted']);
        self::assertSame(0,$this->route('back',$fresh)['accepted']);
        self::assertCount(2,$this->walk->starts);
    }

    public function testOwnedAutomationCanBeReadByThePinnedHost(): void
    {
        $issues = [];
        $scripts = PluginScripts::readScripts(dirname(__DIR__) . '/awww-estrus/assets/rehearsal.json','content.scripts',$issues);
        self::assertSame([], $issues);
        self::assertCount(1, $scripts);
        $guard = $scripts[0]['program'][0];
        self::assertSame('CanWalk', $guard['cond']['left']['call']['function']);
        self::assertSame('approach', $guard['then'][1]['type']);
        self::assertSame('abort', $guard['then'][1]['on_fail']);
        self::assertSame(0, $guard['then'][1]['retries']);
    }

    private function revisit(array $plan): void
    {
        self::assertSame(0,$this->route('left',$plan)['accepted']);
        self::assertSame('left',$this->route('left',['cell'=>0x911]+$plan)['state']);
        self::assertSame(0,$this->route('back',['spot'=>0xf11]+$plan)['accepted']);
        self::assertSame('back',$this->route('back',$plan)['state']);
        self::assertSame(0,$this->route('back',$plan)['accepted']);
    }

    public function testIndependentReturnAndTeachingOnlyAfterTheLearnerWalks(): void
    {
        $plan = $this->agree();
        self::assertSame('proven',$this->exercise($plan));
        self::assertSame([], $this->proposal('teach'));
        self::assertNull($this->bridge->description($this->talk(self::B)));
        $this->revisit($plan);
        self::assertSame('confirmed',$this->exercise($plan));
        self::assertStringContainsString('two separate visits',Rehearsal::vantage($this->store->ledger,7,self::A));
        $this->agree('teach');
        self::assertSame([], $this->bridge->lines($this->talk(self::B)));
        $lesson = $this->agree('demonstrate',self::B);
        self::assertSame(0,$this->route('mark',['spot'=>0xf11]+$lesson)['accepted']);
        self::assertSame(0,$this->route('mark',['ref'=>self::A]+$lesson)['accepted']);
        self::assertNull(Rehearsal::vantage($this->store->ledger,8,self::B));
        self::assertSame('learned',$this->exercise($lesson));
        self::assertSame(self::B,$this->walk->starts[2][0]);
        self::assertStringContainsString('tactic',Rehearsal::vantage($this->store->ledger,8,self::B));
        self::assertSame([], $this->bridge->lines($this->talk(self::B,TurnKind::RECHAT)));
        self::assertNotEmpty($this->bridge->lines($this->talk(self::B)));
        $this->agree('withdraw',self::B);
        self::assertSame([], $this->bridge->lines($this->talk()));
    }

    public function testNewObstructionOnAnotherVisitRevokesRecommendation(): void
    {
        $plan = $this->agree();
        $this->exercise($plan);
        $this->revisit($plan);
        self::assertSame('blind',$this->exercise($plan,0));
        self::assertNull(Rehearsal::vantage($this->store->ledger,7,self::A));
        self::assertSame([], $this->proposal('teach'));
    }

    public function testCurrentActorRequestSessionMarkerAndChoiceAreIndependentGuards(): void
    {
        self::assertSame([], $this->proposal('offer',self::A,'wrong-request'));
        self::assertNull($this->bridge->description($this->talk(self::A,TurnKind::RECHAT)));
        self::assertSame(403,$this->bridge->practice(new PluginRoute('POST','practice',[],'{}'))->status);
        $data = $this->proposal('offer');
        $body = ['ticket'=>$data['drill_key'],'ref'=>self::A,'cell'=>self::ROOM];
        self::assertSame(0,$this->route('accept',['ref'=>self::B]+$body)['accepted']);
        $this->scope['session_id'] = 'another';
        self::assertSame(0,$this->route('accept',$body)['accepted']);
        $this->scope['session_id'] = 's';
        self::assertSame(1,$this->route('decline',$body)['accepted']);
        self::assertSame(0,$this->route('accept',$body)['accepted']);
        $plan = $this->agree();
        self::assertSame(0,$this->route('mark',['spot'=>-123]+$plan)['accepted']);
        self::assertSame(0,$this->route('go',$plan)['accepted']);
        $this->store->ids[self::A] = 99;
        self::assertSame('clear',$this->route('mark',$plan)['state']);
        self::assertSame([], $this->walk->starts);
    }

    public function testCompetingPlanAndCancellationAtHandoff(): void
    {
        $this->occupied = true;
        $go = $this->mark($this->agree());
        self::assertSame('busy',$this->route('go',$go)['state']);
        self::assertSame([], $this->walk->starts);
        $this->occupied = false;
        $go = $this->mark($this->agree('revise'));
        $this->walk->during = function () use ($go) { $this->route('cancel',$go); };
        self::assertSame(0,$this->route('go',$go)['accepted']);
        self::assertSame(['run-1'],$this->walk->stops);
        self::assertArrayNotHasKey('practice',$this->store->ledger);
    }

    public function testReceiptAloneCannotMakeAPositionUseful(): void
    {
        $go = $this->mark($this->agree());
        $this->route('go',$go);
        $this->finish('completed','other');
        $this->finish('completed','plugin:awww-estrus','wrong-id');
        self::assertSame('walking',$this->route('poll',$go)['state']);
        $this->finish();
        self::assertSame('inspect',$this->route('poll',$go)['state']);
        self::assertSame('unknown',$this->route('sample',$go+['n'=>1,'near'=>0,'visible'=>1])['state']);
        self::assertNull(Rehearsal::vantage($this->store->ledger,7,self::A));
        $go = $this->mark($this->agree('revise'));
        $this->route('go',$go);
        $this->finish();
        $this->finish('rewound');
        self::assertSame(0,$this->route('poll',$go)['accepted']);
        self::assertNull(Rehearsal::vantage($this->store->ledger,7,self::A));
    }

    public function testInterruptionAndOldLoadDoNotRestartAWalk(): void
    {
        $go = $this->mark($this->agree());
        $this->route('go',$go);
        self::assertSame('unknown',$this->route('abort',$go)['state']);
        self::assertSame(['run-1'],$this->walk->stops);
        $this->finish();
        self::assertSame(0,$this->route('go',$go)['accepted']);
        $this->store->ledger = ['p'=>'p','s'=>'new'];
        self::assertSame(0,$this->route('mark',$go)['accepted']);
        self::assertSame([], $this->bridge->lines($this->talk()));
    }

    public function testActualBoundWalkerHasAnOwningPluginEvenForNegativeLightFormIds(): void
    {
        $issues = [];
        $script = PluginScripts::readScripts(dirname(__DIR__) . '/awww-estrus/assets/rehearsal.json','content.scripts',$issues)[0];
        $db = $this->createStub(PluginDatabase::class);
        $db->method('fetchAll')->willReturnCallback(static fn(string $sql, array $args) => match ($args[0]) {
            '00' => [['reported_name'=>'Skyrim.esm']],
            'FE001' => [['reported_name'=>'Guide.esl']],
            default => [],
        });
        $host = $this->createStub(PluginContext::class);
        $host->method('database')->willReturn($db);
        $walk = new RehearsalWalk($host);
        foreach ([[self::A,'Skyrim.esm','00013483'],[self::B,'Guide.esl','00000834']] as [$who,$file,$local]) {
            $args = $walk->arguments($who,self::ARCH,'ticket');
            $bound = Chim\Managers\NpcPlanManager\NpcScriptLibrary::withArguments($script['params'],$script['program'],$args);
            $nodes = (new Chim\Managers\NpcPlanManager\NpcScriptValidator(null,''))->normalize($bound)['program'][0];
            $actor = ['plugin'=>$file,'id'=>$local];
            self::assertSame($actor,$nodes['cond']['left']['call']['args'][0]['form']);
            self::assertSame($actor,$nodes['then'][0]['value']['form']);
            self::assertSame(['var'=>'companion'],$nodes['then'][1]['actor']);
            self::assertSame(['plugin'=>'','id'=>'00000F10'],$nodes['then'][1]['step']['target']['form']);
        }
        $this->expectException(InvalidArgumentException::class);
        $walk->arguments(0x1001234,self::ARCH,'ticket');
    }

    public function testNativeDirectRootMayAlsoOpenRechatButRepliesCannotAct(): void
    {
        $input = $this->scope + ['chain_id'=>'c','rechat_mode'=>'conversational',
            'dialogue'=>['input_mode'=>'voice','speaker_rid'=>'00000014'],
            'routing'=>['target_mode'=>'direct','listener_rid'=>'00013483']];
        $this->bridge->request(new DialogueRequestPayload($input));
        self::assertNotNull($this->bridge->description(new ContextSectionsPayload('p',7,0,'c',[])));
        self::assertNull($this->bridge->description(new ContextSectionsPayload('p',7,0,'c',[],turnKind:TurnKind::RECHAT)));
        unset($input['rechat_mode']);
        $input['dialogue']['speaker_rid'] = '00023483';
        $this->bridge->request(new DialogueRequestPayload($input));
        self::assertNull($this->bridge->description(new ContextSectionsPayload('p',7,0,'c',[])));
    }

    public function testDroppedAcceptCanBeCancelledBeforeOrAfterCommit(): void
    {
        $ticket=$this->proposal('offer')['drill_key'];
        $key=['key'=>$ticket,'ref'=>self::A];
        self::assertSame(0,$this->route('cancel',['ref'=>self::B]+$key)['accepted']);
        self::assertSame(1,$this->route('cancel',$key)['accepted']);
        self::assertSame(0,$this->route('accept',['ticket'=>$ticket,'ref'=>self::A,'cell'=>self::ROOM])['accepted']);
        $plan=$this->agree();
        self::assertSame(0,$this->route('cancel',$key)['accepted']);
        self::assertSame('clear',$this->route('cancel',$plan)['state']);
        $this->agree();
        self::assertSame([], $this->walk->starts);
    }

    public function testExpiredWalkCannotStallTheNextNegotiation(): void
    {
        $go = $this->mark($this->agree());
        $this->route('go',$go);
        $this->store->ledger['practice']['plan']['expires'] = time()-1;
        $this->finish();
        self::assertNull(Rehearsal::vantage($this->store->ledger,7,self::A));
        self::assertStringContainsString('revise',$this->bridge->description($this->talk()));
        $this->agree('revise');
        self::assertSame(['run-1'],$this->walk->stops);
        self::assertSame(0,$this->route('poll',$go)['accepted']);
    }

    public function testHeldOrderAndDuplicateStepCannotBecomeSight(): void
    {
        $go = $this->mark($this->agree());
        $this->route('go',$go);
        $this->bridge->finished(new NpcPlanFinishedEvent('p','run-1','script',null,'failed','node: player_order_held','plugin:awww-estrus'));
        self::assertSame('held',$this->route('poll',$go)['state']);
        self::assertSame([], $this->walk->stops);
        $go = $this->mark($this->agree('revise'));
        $this->route('go',$go);
        $this->finish();
        $this->route('poll',$go);
        $sample = ['near'=>1,'visible'=>1]+$go;
        self::assertSame(0,$this->route('sample',['n'=>2]+$sample)['accepted']);
        self::assertSame(1,$this->route('sample',['n'=>1]+$sample)['accepted']);
        self::assertSame(0,$this->route('sample',['n'=>2]+$sample)['accepted']);
        self::assertNull(Rehearsal::vantage($this->store->ledger,7,self::A));
    }

    public function testMovedLandmarkRetiresPastRecommendationOnlyForTheAgreedReference(): void
    {
        $plan = $this->agree();
        $this->exercise($plan);
        self::assertSame(0,$this->route('changed',['spot'=>self::ARCH+1]+$plan)['accepted']);
        self::assertNotNull(Rehearsal::vantage($this->store->ledger,7,self::A));
        self::assertSame('changed',$this->route('Changed',$plan)['state']);
        self::assertNull(Rehearsal::vantage($this->store->ledger,7,self::A));
        self::assertStringContainsString('landmark',$this->bridge->lines($this->talk())[0]);
    }
}
