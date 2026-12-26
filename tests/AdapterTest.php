<?php
declare(strict_types=1);

use Awww\Estrus\{Department, Gateway, Storage};
use Chim\Managers\PluginManager\Api\{GameService, Hooks, PluginDatabase, PluginRoute, TurnKind};
use Chim\Managers\PluginManager\Api\Payload\{ContextSectionsPayload, DialogueRequestPayload, TurnRequestedPayload, UnpromptedDecisionPayload};
use Chim\Testing\PluginTestCase;
use Chim\Managers\PluginManager\{ManifestReader, PluginFailures, PluginHost, PluginRegistry};

final class AdapterTest extends PluginTestCase
{
    private const P = '11111111-1111-4111-8111-111111111111';
    private const S = '22222222-2222-4222-8222-222222222222';
    private const T = '33333333-3333-4333-8333-333333333333';
    private const CHAIN = '44444444-4444-4444-8444-444444444444';
    private const ID = 'awww-estrus';
    private const FF = -16771255; // FF001749
    private array $session = ['playthrough_id' => self::P, 'session_id' => self::S];
    private array $sent = [];
    private bool $answer = true;
    private array $proofOutcomes = [];
    private array $observation = ['active'=>1,'scene'=>'Estrus_Tentacle01_S41','count'=>1];
    private ?Closure $afterProof = null;
    private Storage $store;
    private Gateway $bridge;
    private Department $overview;

    protected function setUp(): void
    {
        parent::setUp();
        $db = $this->createStub(PluginDatabase::class);
        $db->method('transactional')->willReturnCallback(fn(callable $f) => $f());
        $db->method('fetchOne')->willReturnCallback(fn(string $sql,array $args=[]) =>
            str_contains($sql,'core_dialogue_request') ? $this->session+['request_id'=>self::T,'roots'=>1]
                : (str_contains($sql, 'core_playthrough') ? $this->session : ['locked' => 1]));
        $game = $this->createStub(GameService::class);
        $game->method('sendModEvent')->willReturnCallback(function (string $name, array $payload): bool {
            $this->sent[] = [$name, $payload];
            if ($name === 'control') { return true; }
            if ($this->answer) {
                foreach ([['nonce'=>str_repeat('x',32)], ['run'=>2], ['ref'=>0x13483], [], []] as $patch) {
                    $this->proofOutcomes[] = $this->bridge->proof(new PluginRoute('POST','proof',[],
                        json_encode($patch + $payload + $this->observation),[], $this->session))->body['accepted'];
                }
            }
            if ($this->afterProof !== null) {
                ($this->afterProof)();
            }
            return $this->answer;
        });
        $this->useService('database', $db);
        $this->useService('game', $game);
        $this->loadPlugin(dirname(__DIR__) . '/awww-estrus', ['chance' => 100]);
        $this->host()->handleRoute(self::ID, 'POST', 'pulse', '{}');
        $this->store = new class($this->context()) extends Storage {
            public int $id = 71;
            public array $resolved = [];
            public array $members = [['characterId'=>71,'rid'=>'00013483']];
            public ?bool $child = false;
            public bool $dead = false;
            public ?string $seen = null;
            public function actor(string $rid): ?array {
                return in_array($rid, ['00013483', '00023483', 'FF001749', 'FE001834'], true)
                    ? ['characterId' => $this->resolved[$rid] ?? $this->id, 'rid' => $this->seen ?? $rid, 'name' => 'Same Name',
                       'isChild' => $this->child, 'isDead' => $this->dead] : null;
            }
            public function party(): array { return $this->members; }
        };
        $this->bridge = new Gateway($this->context(), $this->store,
            fn(array $wire, int $stop) => $game->sendModEvent('proof', $wire));
        $this->overview = new Department($this->store);
    }

    private function pulse(array $overrides = []): array
    {
        $packet = $overrides + ['run' => 1, 'step' => 1, 'ref' => 0x13483,
            'scene' => 'Estrus_Tentacle01_S41', 'count' => 1, 'mode' => 0];
        return $this->bridge->pulse(new PluginRoute('POST','pulse',[],json_encode($packet),[], $this->session))->body;
    }

    private function ask(string $rid = '00013483', string $chain = self::CHAIN): void
    {
        $in = new DialogueRequestPayload($this->session + ['chain_id' => $chain,
            'dialogue'=>['speaker_rid'=>'00000014','input_mode'=>'voice'],
            'routing' => ['target_mode'=>'direct','listener' => ['reference_type' => 'actor', 'rid' => $rid]]]);
        self::assertSame($in, $this->bridge->request($in));
    }

    private function section(int $id = 71, string $chain = self::CHAIN): array
    {
        return $this->bridge->sections(new ContextSectionsPayload(self::P, $id, 51, $chain, [], 'Same Name'))->pluginSections();
    }

    private function summary(?int $id = 71): array
    {
        return $this->overview->overview(['playthroughId'=>self::P, 'sessionId'=>self::S, 'characterId'=>$id]);
    }

    private function field(string $op, array $more = []): array
    {
        $packet = $more + ['op'=>$op,'ref'=>0x13483,'run'=>1];
        return $this->bridge->field->route(new PluginRoute('POST','field',[],json_encode($packet),[], $this->session))->body;
    }

    private function companions(): void
    {
        $this->store->members[] = ['characterId'=>72,'rid'=>'00023483'];
        $this->store->members[] = ['characterId'=>73,'rid'=>'FE001834'];
        $this->store->resolved += ['00023483'=>72,'FE001834'=>73];
    }

    public function testPlacedIdentityRequiresCurrentCompanions(): void
    {
        $this->companions();
        self::assertSame(71,$this->store->placed(0x13483));
        self::assertSame(73,$this->store->placed(0xFE001834 - 0x100000000));
        self::assertNull($this->store->placed(0xFE001834));
        $this->store->members[] = ['characterId'=>71,'rid'=>'FF001749'];
        self::assertNull($this->store->placed(self::FF));
        self::assertNull($this->store->placed(0x13483));
        $this->store->members=[];
        self::assertNull($this->store->placed(0x13483));
    }

    public function testRecentWitnessBeatsJsonbKeyOrder(): void
    {
        $this->companions();
        $first = ['ref'=>0xFE001834-0x100000000];
        $w = ['observer'=>0x23483];
        $this->pulse($first);
        $this->field('begin',$first+['cell'=>0x199]);
        self::assertSame(1,$this->field('seen',$first+$w)['ok']);
        self::assertSame(1,$this->field('saw_stop',$first+$w)['ok']);
        $this->pulse($first+['step'=>2,'mode'=>1]);
        $this->pulse(['run'=>2]);
        $this->field('begin',['run'=>2,'cell'=>0x199]);
        self::assertSame(1,$this->field('seen',['run'=>2]+$w)['ok']);
        $this->store->edit(static function (&$l) { ksort($l['field']); });
        $this->ask('00023483');
        $line=json_encode($this->section(72));
        self::assertStringContainsString('did not witness an outcome',$line);
        self::assertStringNotContainsString('restraint stopped',$line);
    }

    public function testSignalAndWitnessRequireEvidence(): void
    {
        $this->companions();
        $w=['observer'=>0x23483];
        self::assertSame(0,$this->field('watch')['ok']);
        $this->pulse();
        $begin=$this->field('begin',['cell'=>0x199]);
        self::assertSame(0x23483,$begin['w0']);
        self::assertSame(3,$begin['seconds']);
        self::assertSame(0,$this->field('stayed')['ok']);
        self::assertSame(0,$this->field('watch',['run'=>2])['ok']);
        self::assertSame(1,$this->field('watch')['ok']);
        self::assertSame(0,$this->field('stayed')['ok']);
        $this->ask();
        $line=json_encode($this->section());
        self::assertStringContainsString('signalled an intention',$line);
        self::assertStringNotContainsString('still in sight',$line);
        $this->store->edit(static function (&$l) { $l['field'][71]['signalAt'] -= 3; });
        self::assertSame(1,$this->field('stayed')['ok']);
        self::assertSame(0,$this->field('distance')['ok']);
        $this->ask();
        self::assertStringContainsString('still in sight',json_encode($this->section()));
        self::assertSame(1,$this->field('seen',$w)['ok']);
        self::assertSame(0,$this->field('saw_stop',['observer'=>0xFE001834 - 0x100000000])['ok']);
        $this->ask('00023483');
        $clue=json_encode($this->section(72));
        self::assertStringContainsString('You saw',$clue);
        self::assertDoesNotMatchRegularExpression('/climax|watch|signall|broke free|stopped|Same Name/i',$clue);
        self::assertSame([], $this->section(72));
        $this->ask('FE001834');
        self::assertSame([], $this->section(73));
        self::assertSame(1,$this->field('saw_stop',$w)['ok']);
        $this->pulse(['step'=>2,'mode'=>2]);
        self::assertSame(0,$this->field('seen',['observer'=>0xFE001834 - 0x100000000])['ok']);
        $this->ask('00023483');
        $clue=json_encode($this->section(72));
        self::assertStringContainsString('stopped',$clue);
        self::assertStringNotContainsString('broke free',$clue);
        $this->ask('00023483');
        $this->store->resolved['00023483']=73;
        self::assertSame([], $this->section(72));
        $this->session['session_id']=self::T;
        self::assertSame(0,$this->field('watch')['ok']);
    }

    public function testWarningRequiresNewVisitDisplayAndInformedSharing(): void
    {
        $this->companions();
        $this->pulse();
        $cell=['cell'=>0x199];
        $this->field('begin',$cell);
        $this->field('space');
        $this->field('seen',['observer'=>0x23483]);
        $this->pulse(['step'=>2,'mode'=>4]);
        $this->ask();
        self::assertStringContainsString('space',json_encode($this->section()));
        self::assertSame(0,$this->field('return',$cell)['ok']);
        self::assertSame(0,$this->field('left',['cell'=>0x198])['ok']);
        self::assertSame(1,$this->field('left',$cell)['ok']);
        self::assertSame(0,$this->field('return',['cell'=>0x198])['ok']);
        $token=$this->field('return',$cell)['grant'];
        self::assertMatchesRegularExpression('/^[0-9a-f]{16}$/',$token);
        self::assertSame(0,$this->field('return',$cell)['ok']);
        $display=$cell+['grant'=>$token];
        $share=$display+['observer'=>0x23483];
        self::assertSame(0,$this->field('share',$share)['ok']);
        self::assertSame(1,$this->field('displayed',$display)['ok']);
        self::assertSame(0,$this->field('displayed',$display)['ok']);
        self::assertSame(0,$this->field('share',$display+['observer'=>0xFE001834 - 0x100000000])['ok']);
        self::assertSame(1,$this->field('share',$share)['ok']);
        self::assertSame(0,$this->field('share',$share)['ok']);
        $this->ask('00023483');
        self::assertStringContainsString('caution',json_encode($this->section(72)));
        $this->ask('00023483');
        $this->bridge->settingsChanged(new \Chim\Managers\PluginManager\Api\Payload\SettingsChangedEvent(
            ['aftermath'],['aftermath'=>30],['aftermath'=>0]));
        self::assertSame([], $this->section(72));
        self::assertSame(0,$this->field('left',$cell)['ok']);
    }

    public function testChoiceRequiresSchemaFocusVerifiedRenderAndSameActor(): void
    {
        $schema = new \Chim\Managers\PluginManager\Api\Payload\ResponseSchemaPayload();
        $field=$this->bridge->field;
        self::assertSame([], $field->schema($schema)->fields);
        $this->pulse();
        $this->pulse(['step'=>2,'mode'=>1]);
        $ask=fn()=> $this->bridge->request(new DialogueRequestPayload($this->session+['chain_id'=>self::CHAIN,
            'dialogue'=>['speaker_rid'=>'00000014','input_mode'=>'standard'],'routing'=>['target_mode'=>'direct','listener_rid'=>'00013483']]));
        $ask();
        $fields=array_keys($field->schema($schema)->fields);
        self::assertSame(['awww_next'],$fields);
        $choose=fn($id,$choice)=>$field->checked(new \Chim\Managers\PluginManager\Api\Payload\ReplyCheckedPayload(
            self::T,$id,['awww_next'=>$choice],$fields));
        $choose(71,'talk_later');
        self::assertSame('quiet',$this->store->read()['field'][71]['choice']);
        $ask();
        $field->schema($schema);
        $this->section();
        $choose(72,'talk_later');
        self::assertSame('quiet',$this->store->read()['field'][71]['choice']);
        $ask();
        $field->schema($schema);
        $this->section();
        $field->checked(new \Chim\Managers\PluginManager\Api\Payload\ReplyCheckedPayload(
            'wrong',71,['awww_next'=>'talk_later'],$fields));
        self::assertSame('quiet',$this->store->read()['field'][71]['choice']);
        foreach (['check_exit','talk_later','publish'] as $choice) {
            $ask();
            $field->schema($schema);
            $this->section();
            $choose(71,$choice);
            self::assertSame($choice==='publish'?'quiet':$choice,$this->store->read()['field'][71]['choice']);
        }
        $ask();
        $this->bridge->field->forget(new PluginRoute('POST','forget',[],'{"confirm":"forget"}',[],$this->session));
        self::assertSame([], $this->section());
        self::assertEmpty($this->store->read()['field'] ?? []);
    }

    public function testSavedRecallChangeRevokesIssuedContextEvenInAnOlderRequest(): void
    {
        self::assertSame(1, $this->pulse()['accepted']);
        self::assertSame(1, $this->pulse(['step'=>2,'mode'=>4])['accepted']);
        $this->ask();
        self::assertNotEmpty($this->section());
        $this->ask();
        $settings = new \Chim\Managers\PluginManager\Api\Payload\SettingsChangedEvent(
            ['aftermath'], ['aftermath'=>30], ['aftermath'=>0]);
        $this->host()->notifyFor(self::ID, Hooks::PLUGIN_SETTINGS_CHANGED, $settings);
        self::assertSame([], $this->section(), 'The earlier direct request must lose the grant.');
        $this->ask();
        self::assertSame([], $this->section(), 'A stale caller must not restore a revoked grant.');
        self::assertNotEmpty($this->summary()['items'], 'Neutral delivery counts remain separate.');
        self::assertSame([], $this->failures());
    }

    public function testCurrentRecallCeilingWithNoSettingsEvent(): void
    {
        $this->pulse();
        $this->pulse(['step'=>2,'mode'=>1]);
        $this->ask();
        $original = $this->bridge;
        $context = $this->createStub(\Chim\Managers\PluginManager\Api\PluginContext::class);
        $context->method('setting')->willReturn(0);
        $this->bridge = new Gateway($context, $this->store, static fn() => false);
        self::assertSame([], $this->section());
        $this->ask();
        $this->bridge = $original;
        self::assertSame([], $this->section(), 'An off request must not grant a private section.');
        self::assertSame(1, $this->pulse(['run'=>2])['accepted']);
        $this->ask();
        self::assertNotEmpty($this->section());
    }

    public function testNativeRegistryAndPublicRoutes(): void
    {
        $host = $this->host();
        self::assertSame(403, $host->handleRoute(self::ID,'POST','pulse','{}')->status);
        self::assertSame(403, $host->handleRoute(self::ID,'POST','proof','{}')->status);
        self::assertSame(403, $host->handleRoute(self::ID,'GET','status','')->status);
        self::assertNull($host->handleRoute(self::ID,'GET','pulse',''));
        self::assertSame(0, $host->handleRoute(self::ID,'POST','pulse','{"ref":20}',[], $this->session)->body['accepted']);
        $service = $host->service(self::ID, self::ID, 'department');
        self::assertSame([], $service->overview([])['items']);
        self::assertTrue($host->isUsedBy(self::ID, Hooks::PLUGIN_TURN_REQUESTED));
        self::assertSame([], $this->failures());
    }

    public function testOnlyGamePageCanRequestAnEligibleLocalChoice(): void
    {
        $host=$this->host();
        self::assertSame(403,$host->handleRoute(self::ID,'POST','control','{}')->status);
        $use=fn(array $body, ?array $scope=null)=>$host->handleRoute(self::ID,'POST','control',json_encode($body),[],$scope ?? $this->session)->body;
        foreach (['keep_watch','drill_mark','task','invented'] as $op) {
            self::assertSame(['queued'=>0],$use(['op'=>$op]));
        }
        $this->pulse();
        self::assertSame(['queued'=>0],$use(['op'=>'keep_watch','ref'=>20]));
        self::assertSame(['queued'=>0],$use(['op'=>'keep_watch'],['session_id'=>self::T]+$this->session));
        self::assertSame([], $this->sent);
        self::assertSame(['queued'=>1],$use(['op'=>'keep_watch']));
        self::assertSame(['control',['op'=>'keep_watch','run'=>1,'ref'=>0x13483]],$this->sent[0]);
        self::assertArrayNotHasKey('signal',$this->store->read()['field'][71]);
        $this->pulse(['step'=>2,'mode'=>1]);
        self::assertSame(['queued'=>0],$use(['op'=>'give_space']));
    }

    public function testDepartmentCanDiscoverAnOptionalOwner(): void
    {
        $root = dirname(__DIR__);
        $reader = new ManifestReader();
        $consumer = $reader->read(__DIR__ . '/fixtures/questionable-decisions');
        $provider = $reader->read($root . '/awww-estrus');
        $make = fn(array $manifests) => new PluginHost(PluginRegistry::build($manifests, [], $root),
            $root, $this->createStub(PluginFailures::class), contextFactory:fn() => $this->context());
        self::assertNull($make([$consumer])->service($consumer->id, $provider->id, 'department'));
        $host = $make([$consumer,$provider]);
        $service = $host->service($consumer->id, $provider->id, 'department');
        self::assertInstanceOf(Department::class, $service);
        self::assertSame(['version'=>1,'title'=>'Awww! · Estrus','summary'=>'No current activity.','items'=>[]],
            $service->overview(['playthroughId'=>self::P,'sessionId'=>self::S,'characterId'=>null]));
        self::assertNull($host->lastFailure());
        $this->expectException(InvalidArgumentException::class);
        $host->service('unrelated-plugin', $provider->id, 'department');
    }

    public function testLateOutcomeIsScopedToTheExactOriginalRun(): void
    {
        $report = function (array $patch = [], ?array $scope = null) {
            $body = $patch + ['ref'=>0x13483, 'run'=>1, 'mode'=>2];
            return $this->bridge->outcome(new PluginRoute('POST','outcome',[],json_encode($body),[],
                $scope ?? $this->session))->body['accepted'];
        };
        self::assertSame(403, $this->host()->handleRoute(self::ID,'POST','outcome','{}')->status);
        $this->pulse();
        self::assertSame(0, $report());
        self::assertSame(1, $this->pulse(['step'=>2,'mode'=>4])['accepted']);
        foreach ([['run'=>2], ['ref'=>self::FF], ['mode'=>3], ['mode'=>'1'], ['mode'=>true], ['count'=>6]] as $bad) {
            self::assertSame(0, $report($bad));
        }
        self::assertSame(0, $report([], ['session_id'=>self::T] + $this->session));
        $this->store->id = 72;
        self::assertSame(0, $report());
        $this->store->resolved = ['00013483'=>71, 'FE001834'=>72];
        $next = $this->pulse(['run'=>2,'ref'=>0xFE001834-0x100000000]);
        self::assertSame(1, $report());
        self::assertSame(1, $report());
        self::assertSame(0, $report(['mode'=>1]));
        $this->ask();
        self::assertStringContainsString('broke free',json_encode($this->section()));
        self::assertSame($next, $this->pulse(['run'=>2,'ref'=>0xFE001834-0x100000000]));
        $this->pulse(['run'=>3]);
        self::assertSame(0,$report());
        $this->ask();
        self::assertStringNotContainsString('broke free',json_encode($this->section()));
    }

    public function testConfirmedDynamicClosureStillNeedsCurrentProof(): void
    {
        $this->pulse(['ref'=>self::FF]);
        $this->pulse(['ref'=>self::FF,'mode'=>4,'step'=>2]);
        $send = fn() => $this->bridge->outcome(new PluginRoute('POST','outcome',[],json_encode(
            ['ref'=>self::FF,'run'=>1,'mode'=>2]),[], $this->session))->body['accepted'];
        self::assertSame(1,$send());
        $this->answer = false;
        $this->ask('FF001749');
        self::assertEmpty($this->section());
        $this->observation = ['active'=>0,'scene'=>'','count'=>-1];
        $this->answer = true;
        $this->ask('FF001749', self::T);
        self::assertStringContainsString('broke free',json_encode($this->section(71,self::T)));
        $this->session['session_id'] = self::T;
        self::assertSame(0,$send());
    }

    public function testIdentityAndNoPublicHistory(): void
    {
        foreach ([0,20,4294967297,[],null,true,'12'] as $bad) {
            self::assertSame(0, $this->pulse(['ref'=>$bad])['accepted']);
        }
        foreach ([true,null] as $child) {
            $this->store->child = $child;
            self::assertSame(0, $this->pulse()['accepted']);
        }
        $this->store->child = false;
        $this->store->dead = true;
        self::assertSame(0, $this->pulse()['accepted']);
        $this->store->dead = false;
        $this->store->seen = '00023483';
        self::assertSame(0, $this->pulse()['accepted']);
        $this->store->seen = null;
        self::assertSame(1, $this->pulse()['accepted']);
        self::assertEmpty($this->section());
        $this->ask();
        self::assertNotEmpty($this->section());
        self::assertEmpty($this->section(72));
        self::assertEmpty($this->section(71,'not_this_request'));
        self::assertSame(0, $this->pulse(['ref'=>self::FF,'step'=>2])['accepted']);
        $this->store->id = 72;
        self::assertSame(0, $this->pulse(['step'=>2])['accepted']);
        self::assertEmpty($this->section());
        self::assertEmpty($this->summary()['items']);
    }

    public function testSingleTurnAndReload(): void
    {
        $offer = $this->pulse();
        self::assertSame('cry', $offer['kind']);
        $turn = fn(int $id, string $ticket) => new TurnRequestedPayload(self::T, self::P,
            'plugin.awww-estrus.cry', $id, 'Same Name', 51, ['ticket'=>$ticket]);
        self::assertFalse($this->bridge->turn($turn(72,$offer['ticket']))->isReady());
        self::assertFalse($this->bridge->turn($turn(71,'wrong'))->isReady());
        $t = $turn(71,$offer['ticket']);
        $answer = $this->bridge->turn($t);
        self::assertTrue($answer->isReady());
        self::assertSame('short', $answer->length);
        self::assertLessThanOrEqual(14, $answer->maxWords);
        self::assertFalse($this->bridge->turn($t)->isReady());
        self::assertSame(1, $this->pulse(['step'=>2,'ticket'=>$offer['ticket'],'turn'=>self::T,'result'=>1,'reason'=>''])['accepted']);
        $this->ask();
        self::assertNotEmpty($this->section());
        $this->session['session_id'] = self::T;
        self::assertEmpty($this->section());
        self::assertEmpty($this->summary()['items']);
        self::assertSame(0, $this->pulse(['step'=>3])['accepted']);
    }

    public function testBusyBeforeTurnAdmissionAcrossCompiledListenerAndGateway(): void
    {
        $proc=proc_open(['python','-B',__DIR__.'/busy_wire.py'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
        self::assertIsResource($proc);
        try {
            foreach ([1,2,3,4] as $step) {
                $raw=fgets($pipes[1]);
                self::assertNotFalse($raw);
                $packet=json_decode($raw,true,flags:JSON_THROW_ON_ERROR);
                self::assertSame($step,$packet['step']);
                if ($step===2) {
                    self::assertSame(['',0,'busy'],[$packet['turn'],$packet['result'],$packet['reason']]);
                }
                $reply=$this->bridge->pulse(new PluginRoute('POST','pulse',[],$raw,[],$this->session))->body;
                fwrite($pipes[0],json_encode($reply)."\n");
                self::assertSame(1,$reply['accepted'],'Rejected compiled pulse '.$raw);
                if ($step===2) {
                    self::assertSame(['',1],[$reply['ticket'],$reply['wait']]);
                }
                if ($step===3) {
                    self::assertSame('cry',$reply['kind']);
                }
            }
            $status=fgets($pipes[1]);
            self::assertNotFalse($status);
            self::assertSame(['turns'=>1,'active'=>false],json_decode($status,true));
            $this->ask();
            self::assertStringContainsString('encounter has ended',json_encode($this->section()));
        } finally {
            fclose($pipes[0]);
            fclose($pipes[1]);
            $error=stream_get_contents($pipes[2]);
            fclose($pipes[2]);
            $code=proc_close($proc);
        }
        self::assertSame(0,$code,$error);
    }

    public function testBusyDefersRatherThanRecursingAndStaysInOrder(): void
    {
        $offer = $this->pulse(['count'=>0]);
        self::assertSame('stage', $offer['kind']);
        $busy = ['step'=>2,'ticket'=>strtoupper($offer['ticket']), 'turn'=>self::T,
            'count'=>0, 'result'=>0, 'reason'=>'BuSy'];
        $rest = $this->pulse($busy);
        self::assertSame(1,$rest['accepted']);
        self::assertSame('', $rest['ticket'], 'Never recurse into an already occupied floor');
        self::assertSame(1, $rest['wait']);
        self::assertSame($rest,$this->pulse(array_reverse($busy, true)));
        $retry = $this->pulse(['step'=>3,'count'=>0]);
        self::assertSame('stage',$retry['kind']);
        self::assertNotSame($offer['ticket'],$retry['ticket']);
        foreach ([4=>2, 6=>4, 8=>4] as $step=>$delay) {
            $again = $this->pulse(['step'=>$step, 'ticket'=>$retry['ticket']] + $busy);
            self::assertSame('', $again['ticket']);
            self::assertSame($delay, $again['wait']);
            $retry = $this->pulse(['step'=>$step+1,'count'=>0]);
        }
        self::assertSame('cry',$this->pulse(['step'=>10,'count'=>1])['kind']);
    }


    public function testPreClaimRefusalsCannotReplayAnOffer(): void
    {
        $run = 0;
        foreach ([[0, 'no_speaker'], [0,'not_supported'], [0,'character_mismatch'], [0, 'not_queued'],
                  [0, 'server_skipped'], [-1, 'refused'], [-1, 'no_answer']] as [$result, $reason]) {
            $offer = $this->pulse(['run'=>++$run, 'count'=>0]);
            self::assertSame('stage', $offer['kind']);
            $ack = $this->pulse(['run'=>$run, 'count'=>0, 'step'=>2, 'ticket'=>$offer['ticket'],
                'turn'=>self::T, 'result'=>$result, 'reason'=>$reason]);
            self::assertSame(1, $ack['accepted']);
            self::assertSame('', $ack['ticket'], $reason.' must not immediately issue a turn for the same offer');
            self::assertSame('', $this->pulse(['run'=>$run, 'count'=>0, 'step'=>3])['ticket']);
            self::assertSame('0 lines delivered · 0 waiting', $this->summary()['items'][0]['detail']);
        }
    }

    public function testRefusedCryCannotStartQueuedRemarkInsideTheCallback(): void
    {
        $run = 0;
        foreach ([[0,'no_speaker',self::T], [0,'not_queued',''], [-1,'refused',self::T]] as [$result, $reason, $id]) {
            $first = $this->pulse(['run'=>++$run]);
            self::assertSame('cry',$first['kind']);
            $ack = ['run'=>$run, 'step'=>2, 'ticket'=>$first['ticket'], 'turn'=>$id, 'result'=>$result, 'reason'=>$reason];
            $reply = $this->pulse($ack);
            self::assertSame(1, $reply['accepted']);
            self::assertSame('', $reply['ticket'], 'Do not attempt a second line in a refusal callback');
            self::assertSame(1, $reply['wait']);
            self::assertSame($reply, $this->pulse($ack));
            $next = $this->pulse(['run'=>$run, 'step'=>3]);
            self::assertSame('stage', $next['kind']);
            self::assertNotSame($first['ticket'], $next['ticket']);
        }
    }

    public function testUnrelatedRefusalsCannotCancelAnAdmittedTurn(): void
    {
        $offer = $this->pulse();
        $turn = new TurnRequestedPayload(self::T,self::P,'plugin.awww-estrus.cry',71,'Same Name',51,['ticket'=>$offer['ticket']]);
        self::assertTrue($this->bridge->turn($turn)->isReady());
        foreach ([[2,'',0,'not_queued'], [3,self::CHAIN,-1,'refused'], [4,self::CHAIN,0,'busy'], [5,'',0,'busy']] as [$step, $id, $result, $reason]) {
            $ack = $this->pulse(['step'=>$step, 'ticket'=>$offer['ticket'], 'turn'=>$id, 'result'=>$result, 'reason'=>$reason]);
            self::assertSame(1, $ack['accepted']);
            self::assertSame('', $ack['ticket']);
            self::assertSame('0 lines delivered · 2 waiting', $this->summary()['items'][0]['detail']);
        }
        $this->pulse(['step'=>6,'ticket'=>$offer['ticket'],'turn'=>self::T,'result'=>1,'reason'=>'']);
        self::assertSame('1 line delivered · 1 waiting', $this->summary()['items'][0]['detail']);
    }

    public function testActiveAndPriorActorsNeverShareAnOffer(): void
    {
        $a = $this->pulse(['count'=>0]);
        $this->ask();
        $this->store->id = 72;
        $b = $this->pulse(['run'=>2, 'ref'=>0xFE001834-0x100000000, 'count'=>0]);
        self::assertSame(1,$b['accepted']);
        self::assertNotSame($a['ticket'],$b['ticket']);
        self::assertSame(0, $this->pulse(['run'=>1,'step'=>2])['accepted']);
        $wrong = new TurnRequestedPayload(self::T,self::P,'plugin.awww-estrus.stage',72,'Same Name',51,['ticket'=>$a['ticket']]);
        self::assertFalse($this->bridge->turn($wrong)->isReady());
        self::assertEmpty($this->section());
        self::assertEmpty($this->section(72));
        $this->ask('FE001834');
        self::assertNotEmpty($this->section(72));
        self::assertEmpty($this->summary(71)['items']);
    }

    public function testProofMustMatchObservationAtRequestReplyAndConsumption(): void
    {
        $this->pulse(['ref'=>self::FF]);
        $active = $this->observation;
        $done = ['active'=>0,'scene'=>'','count'=>-1];
        foreach ([$done, ['count'=>2]+$active, ['scene'=>'Estrus_Tentacle01_S42']+$active] as $observation) {
            $this->observation = $observation;
            $this->ask('FF001749');
            self::assertEmpty($this->section());
        }
        $this->observation = $active;
        $this->ask('FF001749');
        $this->pulse(['ref'=>self::FF,'step'=>2,'count'=>2]);
        $this->observation['count'] = 2;
        self::assertEmpty($this->section(), 'An observation changed between grant and challenge');
        $this->ask('FF001749');
        $this->afterProof = fn() => $this->pulse(['ref'=>self::FF,'step'=>3,'count'=>2,'mode'=>4]);
        self::assertEmpty($this->section(), 'Stopped after proof and before rendering');
        $this->afterProof = null;
        $this->ask('FF001749');
        self::assertEmpty($this->section(), 'Cannot prove completed context with a live response');
        $this->observation = $done;
        $this->ask('FF001749');
        self::assertNotEmpty($this->section());
    }

    public function testDynamicActorNeedsOneExactProof(): void
    {
        self::assertSame(1, $this->pulse(['ref'=>self::FF])['accepted']);
        $this->ask('FF001749');
        self::assertSame([], $this->sent, 'Do not block the client before HTTP 202');
        self::assertEmpty($this->section(71, 'unrelated'));
        self::assertNotEmpty($this->section());
        self::assertSame('proof', $this->sent[0][0]);
        self::assertSame(self::FF, $this->sent[0][1]['ref']);
        self::assertSame([0,0,0,1,0], $this->proofOutcomes);
        self::assertEmpty($this->section());
        self::assertEmpty($this->summary()['items'], 'No per-character FF attribution without a live proof');
        $this->answer = false;
        $this->ask('FF001749', self::T);
        self::assertEmpty($this->section(71, self::T));
        $this->session['session_id'] = self::T;
        $p = $this->sent[1][1];
        self::assertSame(0, $this->bridge->proof(new PluginRoute('POST','proof',[], json_encode($p),[], $this->session))->body['accepted']);
        self::assertEmpty($this->section(71, self::T));
    }

    public function testProofTransportHonoursDeadlineAndOrigin(): void
    {
        $wire = ['nonce'=>str_repeat('a', 32), 'ref'=>self::FF, 'run'=>1];
        self::assertFalse(\Awww\Estrus\ProofPush::send($wire, hrtime(true) - 5));
        self::assertFalse(\Awww\Estrus\ProofPush::send(['ref'=>0x13483] + $wire,hrtime(true)+90_000_000));
        foreach (['ftp://127.0.0.1/', 'http://bad..host/', 'http://name@localhost/', 'http://localhost/?secret=1',
                  'http://[::1]#fragment', 'http://:1234/'] as $bad) {
            self::assertNull(\Awww\Estrus\ProofPush::relay($bad));
        }
        foreach (['http://127.0.0.1:8102', 'http://[::1]:8102'] as $url) {
            self::assertInstanceOf(\Chim\Managers\GameRpc\GameRpcClient::class, \Awww\Estrus\ProofPush::relay($url));
        }
        foreach (['http://notify-server:8102', 'https://relay.example.invalid/'] as $name) {
            $client = \Awww\Estrus\ProofPush::relay($name);
            if (defined('CURL_VERSION_ASYNCHDNS') && (curl_version()['features'] & CURL_VERSION_ASYNCHDNS)) {
                self::assertInstanceOf(\Chim\Managers\GameRpc\GameRpcClient::class, $client);
            } else {
                self::assertNull($client);
            }
        }
    }

    public function testPartyProjectionAggregatesOnlyCurrentMembers(): void
    {
        $this->store->resolved = ['00013483'=>71, 'FE001834'=>72];
        $this->pulse(['count'=>0]);
        $this->pulse(['step'=>2, 'mode'=>1, 'count'=>0]);
        $this->pulse(['run'=>2, 'ref'=>0xFE001834-0x100000000, 'count'=>0]);
        self::assertSame('0 active · 1 finished · 0 delivered · 0 waiting', $this->summary(null)['items'][0]['detail']);
        $this->store->members[] = ['characterId'=>72, 'rid'=>'fe001834'];
        $whole = $this->summary(null);
        self::assertSame([['title'=>'Party totals','detail'=>'1 active · 1 finished · 0 delivered · 1 waiting']], $whole['items']);
        self::assertDoesNotMatchRegularExpression('/characterId|13483|FE001834|same name|scene in progress|scene finished/i', json_encode($whole));
        foreach ([71,72] as $id) {
            self::assertSame([$id],array_column($this->summary($id)['items'],'characterId'));
        }
        $this->store->members = [];
        self::assertSame([], $this->summary(null)['items']);
    }

    public function testScopePrivacyAndFloor(): void
    {
        $this->pulse();
        $status = $this->bridge->status(new PluginRoute('GET','status',[],'',[], $this->session));
        self::assertSame('active',$status->body['phase']);
        self::assertEqualsCanonicalizing(['phase','last','heard','pending','delivery'], array_keys($status->body));
        self::assertSame(0,$status->body['heard']);
        $s = $this->summary(null);
        self::assertSame(1, $s['version']);
        self::assertCount(1, $s['items']);
        self::assertSame(['title'=>'Party totals','detail'=>'1 active · 0 finished · 0 delivered · 2 waiting'], $s['items'][0]);
        self::assertSame(71, $this->summary(71)['items'][0]['characterId']);
        self::assertDoesNotMatchRegularExpression('/tentacle|orgasm|13483|same name|ticket|nonce/i',json_encode($s));
        self::assertSame([], $this->summary(72)['items']);
        self::assertSame([], $this->summary(-1)['items']);
        self::assertSame($s, $this->summary(null));
        $idle = new UnpromptedDecisionPayload('idle',self::P,51,
            [['characterId'=>71,'name'=>'Same Name'],['characterId'=>72,'name'=>'Same Name']],71);
        self::assertSame([72],array_column($this->bridge->floor($idle)->candidates,'characterId'));
        foreach (['director','rechat','combat_bark','narration'] as $kind) {
            $p = new UnpromptedDecisionPayload($kind,self::P,51,[],71);
            self::assertSame($p, $this->bridge->floor($p));
        }
        $this->pulse(['step'=>2,'mode'=>1]);
        self::assertSame($idle,$this->bridge->floor($idle));
    }
}
