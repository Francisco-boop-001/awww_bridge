<?php
declare(strict_types=1);

// Run with the beta host's PHP and autoloader. No database, game, model or external delivery.
namespace Awww\Estrus;

use RuntimeException;
use Throwable;
use Chim\Managers\PluginManager\Api\Payload\{ContextSectionsPayload, DialogueRequestPayload};
use Chim\Managers\PluginManager\Api\{PluginContext, PluginDatabase, PluginRoute, PluginStore};
use Chim\Managers\PluginManager\Api\Payload\SettingsChangedEvent;
use PHPUnit\Framework\TestCase;

require $argv[1];
require __DIR__ . '/../awww-estrus/src/Storage.php';
require __DIR__ . '/../awww-estrus/src/Promises.php';
require __DIR__ . '/../awww-estrus/src/Encounter.php';
require __DIR__ . '/../awww-estrus/src/Field.php';
require __DIR__ . '/../awww-estrus/src/Gateway.php';

// Isolate the real-time clock from game time in this standalone test process.
function time(): int { return PromiseProof::$wall; }

final class ReminderDesk
{
    public array $rows = [];
    public array $completed = [];
    public bool $reject = false;
    public bool $stale = false;
    public int $attempts = 0;

    public function list(int $id): array
    {
        return ['playthrough_id'=>'p', 'witness'=>['playthrough_id'=>'p','control_revision'=>6],
            'truncated'=>false, 'tasks'=>array_values($this->rows)];
    }

    public function assign(int $id, array $definition): array
    {
        $this->attempts++;
        if ($this->reject) {
            return ['outcome'=>'rejected', 'reason'=>'task_limit'];
        }
        $key = '621f75dd-f43c-48f4-ba27-fa8a2f8ced98';
        $this->rows[$key] = ['task_id'=>$key, 'character_id'=>$id, 'playthrough_id'=>'p', 'state'=>'assigned',
            'revision'=>1, 'format_version'=>1, 'task'=>array_diff_key($definition, ['format_version'=>1]),
            'progress'=>['state'=>'open']];
        return ['outcome'=>'accepted', 'changed'=>true, 'task'=>$this->rows[$key]];
    }

    public function complete(string $key, int $id, int $revision, array $witness): array
    {
        if ($this->stale || $witness !== $this->list($id)['witness'] || $id !== 71 || $revision !== 1) {
            return ['outcome'=>'rejected', 'reason'=>'stale_load'];
        }
        $this->completed[] = $key;
        $this->rows[$key]['progress'] = ['state'=>'completed','definition_revision'=>1];
        return ['outcome'=>'accepted','changed'=>true,'task'=>$this->rows[$key]];
    }
}

final class PromiseProof extends TestCase
{
    private const DAY = 10000000;
    private const REF = 0x13483;
    private const CELL = 0x5167;
    private const DOOR = 0x8891;
    private array $scope = ['playthrough_id'=>'p','session_id'=>'s'];
    public static int $wall = 1_800_000_000;
    private int $event = self::DAY;
    private int $cutoff = 0;
    private bool $loadRace = false;
    private int $checks = 0;
    private array $saved = [];
    private bool $enabled = true;
    private Storage $store;
    private Promises $api;
    private Gateway $gateway;

    private function check(bool $ok, string $why): void
    {
        if (!$ok) {
            throw new RuntimeException($why);
        }
        ++$this->checks;
    }

    private function fresh(string $choice = 'check_exit'): void
    {
        $this->scope = ['playthrough_id'=>'p','session_id'=>'s'];
        self::$wall = 1_800_000_000;
        $this->event = self::DAY;
        $this->cutoff = 0;
        $this->enabled = true;
        $state = [];
        $wire = ['ref'=>self::REF, 'run'=>9, 'step'=>1, 'mode'=>0, 'count'=>0, 'scene'=>'estrus_machine01_s1'];
        $settings = ['cries'=>false,'reactions'=>false,'chance'=>0,'cooldown'=>25,'aftermath'=>30];
        Encounter::pulse($state,$wire,time()-2,$settings);
        Encounter::pulse($state,['step'=>2,'mode'=>4]+$wire,time()-1,$settings);
        $this->saved = ['encounters_v1'=>['s'=>'s','p'=>'p','run'=>9,'current'=>71,
            'members'=>[71=>['rid'=>'00013483','ref'=>self::REF,'run'=>9,'mode'=>4,'state'=>$state]],
            'field'=>[71=>['rid'=>'00013483','run'=>9,'choice'=>$choice,'expires'=>time()+300]]]];
        $db = $this->createStub(PluginDatabase::class);
        $db->method('transactional')->willReturnCallback(function ($f) {
            $snapshot = $this->saved;
            try {
                return $f();
            } catch (Throwable $error) {
                $this->saved = $snapshot;
                throw $error;
            }
        });
        $db->method('fetchOne')->willReturnCallback(fn($sql)=>$this->scope +
            ['gamets'=>$this->event, 'cutoff'=>$this->cutoff, 'roots'=>1]);
        $save = $this->createStub(PluginStore::class);
        $save->method('get')->willReturnCallback(fn($key,$default=null)=>$this->saved[$key] ?? $default);
        $save->method('set')->willReturnCallback(function ($key,$value) {
            $this->saved[$key] = $value;
            if ($key === 'promises_v1' && $this->loadRace) {
                $this->scope['session_id'] = 'replaced';
                $this->loadRace = false;
            }
        });
        $save->method('delete')->willReturnCallback(function ($key) { unset($this->saved[$key]); return true; });
        $ctx = $this->createStub(PluginContext::class);
        $ctx->method('database')->willReturn($db);
        $ctx->method('saveStore')->willReturn($save);
        $ctx->method('setting')->willReturnCallback(fn($name)=>$name === 'aftermath' ? 30 : ($name === 'promises' && $this->enabled));
        $this->store = new class($ctx) extends Storage {
            public ?int $owner = 71;
            public string $origin = 'Skyrim.esm';
            public function party(): array { return $this->owner ? [['characterId'=>$this->owner,'rid'=>'00013483']] : []; }
            public function actor(string $rid): ?array {
                return ['plugin'=>$this->origin,'characterId'=>$this->owner,'rid'=>$rid,'isChild'=>false,'isDead'=>false];
            }
        };
        $this->api = new class($ctx, $this->store) extends Promises {
            public ReminderDesk $desk;
            protected function tasks(): object { return $this->desk; }
        };
        $this->api->desk = new ReminderDesk();
        $this->gateway = new Gateway($ctx, $this->store, static fn()=>false);
    }

    private function post(string $op, string $ticket = '', int $answer = -1, array $patch = [], ?array $scope = null): array
    {
        $packet = $patch + ['op'=>$op,'ref'=>self::REF,'cell'=>self::CELL,'source'=>'Skyrim.esm',
            'door'=>$op === 'follow_up' ? self::DOOR : 0, 'ticket'=>$ticket,'answer'=>$answer];
        return $this->api->route(new PluginRoute('POST','promises',[],json_encode($packet),[], $scope ?? $this->scope))->body;
    }

    private function ticket(string $op, array $patch = []): string
    {
        $reply = $this->post($op,patch:$patch);
        $this->check(($reply['status'] ?? null) === 'ask' && strlen($reply['ticket']) === 32, "$op needs consent " . json_encode($reply));
        $this->check($reply['minute'] === intdiv($this->event*1440,self::DAY),'clock proof');
        return $reply['ticket'];
    }

    private function choose(string $op, int $answer = 1, array $patch = []): array
    {
        return $this->post($op, $this->ticket($op,$patch), $answer, $patch);
    }

    private function direct(int $id = 71, string $rid = '00013483'): string
    {
        return $this->store->edit(fn(array &$ledger)=>$this->api->direct($ledger,$id,$rid));
    }

    private function agree(): void
    {
        $this->check($this->choose('agreement')['status'] === 'saved','Agreement not saved');
    }

    private function lostStop(): void
    {
        $this->fresh();
        $this->agree();
        $this->event += self::DAY;
        $state = [];
        $wire = ['ref'=>self::REF,'run'=>10,'step'=>1,'mode'=>0,'count'=>0,'scene'=>'estrus_machine01_s1'];
        $settings = ['cries'=>false,'reactions'=>false,'chance'=>0,'cooldown'=>25,'aftermath'=>30];
        $pulse = Encounter::pulse($state,$wire,time(),$settings);
        $this->check($pulse['accepted'] === 1,'active pulse fixture');
        $ledger =& $this->saved['encounters_v1'];
        $ledger['run'] = 10;
        $ledger['members'][71] = ['rid'=>'00013483','ref'=>self::REF,'run'=>10,'mode'=>0,'state'=>$state];
        Field::sync($ledger);
    }

    private function dialogueCue(): string
    {
        $chain = '41b56beb-35fa-47ea-b36f-2906e7ccbb49';
        $this->gateway->request(new DialogueRequestPayload($this->scope + ['chain_id'=>$chain,
            'routing'=>['target_mode'=>'direct','listener_rid'=>'00013483'],
            'dialogue'=>['speaker_rid'=>'00000014','input_mode'=>'standard']]));
        $turn = new ContextSectionsPayload('p',71,$this->event,$chain,[],'Companion');
        return json_encode($this->gateway->sections($turn)->pluginSections(), JSON_THROW_ON_ERROR);
    }

    private function verifyLostStop(): void
    {
        $this->lostStop();
        $pulse = $this->saved['encounters_v1']['members'][71];
        foreach ([0,45] as $age) {
            self::$wall = $pulse['state']['at'] + $age;
            $this->check($this->direct() === '' && !str_contains($this->dialogueCue(), 'You agreed to'), 'fresh active cue at ' . $age);
            foreach (['cancel_agreement','follow_up','task'] as $op) {
                $this->check($this->post($op)['status'] === 'unavailable', 'fresh active ' . $op . ' at ' . $age);
            }
        }
        ++self::$wall;
        $status = $this->post('cancel_agreement')['status'];
        $cue = str_contains($this->dialogueCue(),'doorway');
        $this->check($status === 'ask' && $cue, 'lost stop at 46s, cancel=' . $status . ', direct cue=' . (int)$cue);
        $this->check($this->direct() === '', 'duplicate direct cue after lost stop');
        $this->check($this->choose('cancel_agreement')['status'] === 'closed','withdraw after lost stop');
        $this->check($this->saved['encounters_v1']['members'][71] === $pulse, 'timeout manufactured a stop');
        $this->check($this->post('agreement')['status'] !== 'ask', 'timeout invited a new agreement');
        $this->lostStop();
        self::$wall += 46;
        $ticket = $this->ticket('follow_up');
        $this->saved['encounters_v1']['members'][71]['state']['at'] = time();
        $this->check($this->post('follow_up',$ticket,1)['status'] === 'unavailable', 'pulse resumed before confirmation');
        self::$wall += 46;
        $this->check($this->choose('follow_up')['status'] === 'door_note', 'existing follow-up remained blocked');

        $this->lostStop();
        self::$wall += 46;
        $member =& $this->saved['encounters_v1']['members'][71];
        $original = $member;
        foreach ([null, [], 'bad', ['at'=>time()-46], ['at'=>time()+10]+$original['state'],
            ['at'=>'bad']+$original['state'], ['mode'=>4]+$original['state'], ['last_wire'=>[]]+$original['state']] as $i=>$bad) {
            $member = ['state'=>$bad] + $original;
            $this->check($this->direct() === '' && $this->post('cancel_agreement')['status'] === 'unavailable', 'malformed active state ' . $i);
        }
        foreach ([['rid'=>'00023483'], ['ref'=>0x23483], ['run'=>11], ['mode'=>'0'], ['mode'=>4]] as $i=>$bad) {
            $member = $bad + $original;
            $this->check($this->direct() === '' && $this->post('cancel_agreement')['status'] === 'unavailable', 'mismatched active owner ' . $i);
        }
        $member = $original;
        $this->saved['encounters_v1']['run']++;
        $this->check($this->direct() === '' && $this->post('cancel_agreement')['status'] === 'unavailable', 'changed ledger run');
    }

    private function verifyTimeline(): void
    {
        $this->fresh();
        $this->agree();
        $open = $this->saved;
        self::$wall += 10 * 86400;
        $this->event = 2*self::DAY-1;
        $this->check($this->direct() === '' && $this->post('follow_up')['status'] === 'early', 'wall days changed game due time');
        $this->scope['session_id'] = 'loaded';
        $this->event = $this->cutoff = 2*self::DAY;
        $this->check($this->direct() === '' && $this->post('cancel_agreement')['status'] === 'refresh', 'load tick overwrite');
        $this->check($this->saved['promises_v1'] === $open['promises_v1'], 'changed promise at save tick');
        ++$this->event;
        $this->check(str_contains($this->dialogueCue(),'doorway'), 'first new event after load failed');
        $this->check($this->choose('follow_up')['status'] === 'door_note', 'restored check-in failed');
        $this->scope['session_id'] = 'completed';
        $this->check($this->direct() === '' && $this->post('follow_up')['status'] === 'unavailable', 'completion repeated');
        $this->saved = $open;
        $this->scope['session_id'] = 'rewound';
        $this->event = 4*self::DAY-1;
        $ticket = $this->ticket('follow_up');
        ++$this->event;
        $this->check($this->direct() === '' && $this->post('follow_up',$ticket,1)['status'] === 'unavailable', 'expired in flight');
    }

    public function exercise(): void
    {
        $this->verifyLostStop();
        $this->verifyTimeline();
        $this->fresh();
        $this->check($this->api->route(new PluginRoute('POST','promises',[],'{}'))->status === 403,'web accepted');
        $this->enabled = false;
        $this->check($this->post('agreement')['status'] !== 'ask','opted out');
        $this->enabled = true;
        $this->check($this->post('agreement',scope:['playthrough_id'=>'p','session_id'=>'other'])['status'] !== 'ask','stale game');
        foreach ([['ref'=>-16771255],['ref'=>0x23483],['cell'=>0],['cell'=>self::REF],['ref'=>'78979'],['source'=>''],['answer'=>true]] as $bad) {
            $this->check($this->post('agreement',patch:$bad)['status'] !== 'ask','invalid request ' . json_encode($bad));
        }
        foreach ([['choice'=>'quiet'], ['expires'=>time()-1], ['run'=>8]] as $invalid) {
            $this->fresh();
            $this->saved['encounters_v1']['field'][71] = $invalid + $this->saved['encounters_v1']['field'][71];
            $this->check($this->post('agreement')['status'] !== 'ask','ineligible choice');
        }
        $this->fresh();
        $this->saved['encounters_v1']['members'][71]['mode'] = 0;
        $this->check($this->post('agreement')['status'] !== 'ask','active encounter');
        $this->fresh();
        $ticket = $this->ticket('agreement');
        $this->check(!isset($this->saved['promises_v1']),'mere preference became agreement');
        $this->saved['encounters_v1']['field'][71]['choice'] = 'talk_later';
        $this->check($this->post('agreement',$ticket,1)['status'] !== 'saved','changed topic');
        $this->fresh();
        $this->check($this->choose('agreement',0)['status'] === 'closed','decline');
        $this->check($this->post('agreement')['status'] !== 'ask','decline reopened');
        $this->fresh();
        $this->cutoff = $this->event;
        $this->check($this->post('agreement')['status'] !== 'ask','overwriting latest save');
        $this->cutoff = 0;
        $ticket = $this->ticket('agreement');
        $this->check($this->post('task',$ticket,1)['status'] !== 'task_saved','other operation');
        $this->check($this->post('agreement',$ticket,1,['cell'=>0x5168])['status'] !== 'saved','changed room');
        $ticket = $this->ticket('agreement');
        $this->saved['encounters_v1']['agreementOffer']['until'] = time() - 1;
        $this->check($this->post('agreement',$ticket,1)['status'] !== 'saved','expired consent');
        $ticket = $this->ticket('agreement');
        $this->scope['session_id'] = 'second';
        $this->check($this->post('agreement',$ticket,1)['status'] !== 'saved','same actor in another load');
        $this->fresh();
        $ticket = $this->ticket('agreement');
        $this->loadRace = true;
        $this->check($this->post('agreement',$ticket,1)['status'] !== 'saved' && !isset($this->saved['promises_v1']), 'mid-write load');
        $this->fresh();
        $before = $this->saved;
        $this->agree();
        $pending = $this->saved;
        $this->check($this->api->desk->attempts === 0 && isset($pending['promises_v1']),'durable task by default');
        $this->check(!preg_match('/estrus|scene|choice|expires|run|awww|signal|trap|private/i', json_encode($pending['promises_v1'])), 'sensitive persistence');
        $this->check($this->direct() === '' && $this->post('follow_up')['status'] !== 'ask','too soon');
        $this->event += self::DAY;
        $this->check($this->post('follow_up',patch:['cell'=>0x5168])['status'] !== 'ask','wrong room');
        $this->check($this->post('follow_up',patch:['source'=>'Other.esm'])['status'] !== 'ask','same runtime cell, another file');
        $this->check($this->post('follow_up',patch:['door'=>0])['status'] !== 'ask','no sighted door');
        $this->check($this->post('follow_up',patch:['door'=>self::REF])['status'] !== 'ask','actor passed as door');
        $this->check($this->direct(72) === '' && $this->direct(71,'00023483') === '','wrong actor reminder');
        $this->store->origin = 'Replacement.esp';
        $this->check($this->direct() === '' && $this->post('follow_up')['status'] !== 'ask','same RID, new source');
        $this->store->origin = 'Skyrim.esm';
        $this->store->owner = null;
        $this->check($this->direct() === '', 'removed party member');
        $this->store->owner = 71;
        $this->check(str_contains($this->direct(),'door') && $this->direct() === '','private cue once');
        $ticket = $this->ticket('follow_up');
        $this->check($this->post('follow_up',$ticket,1,['door'=>0x8892])['status'] !== 'door_note','changed door');
        $ticket = $this->ticket('follow_up');
        $this->check($this->post('follow_up',$ticket,1)['status'] === 'door_note','real revisit');
        $this->check($this->post('follow_up',$ticket,1)['status'] !== 'door_note','duplicate note');
        $done = $this->saved;
        foreach ([[$done,false],[$before,false],[$pending,true]] as $i=>[$snapshot,$open]) {
            $this->saved = $snapshot;
            $this->scope['session_id'] = "load$i";
            $this->check(($this->post('follow_up')['status'] === 'ask') === $open, 'save restoration ' . $i);
        }
        $this->event += 2*self::DAY;
        $this->check($this->post('follow_up')['status'] !== 'ask' && $this->direct() === '', 'expiry');
        $this->fresh('talk_later');
        $this->agree();
        $this->event += self::DAY;
        $this->check($this->choose('follow_up',1,['cell'=>0x5168,'door'=>0])['status'] === 'meeting_note','quiet meeting');
        $this->fresh();
        $this->agree();
        $this->check($this->choose('cancel_agreement')['status'] === 'closed','withdrawal');
        $this->event += self::DAY;
        $this->check($this->direct() === '' && $this->post('agreement')['status'] !== 'ask','withdrawal reopened');
        $this->fresh();
        $this->agree();
        $ticket = $this->ticket('task');
        $this->store->edit($this->api->forget(...));
        $this->check($this->post('task',$ticket,1)['status'] !== 'task_saved' && !isset($this->saved['promises_v1']), 'forget failed');
        $this->fresh();
        $this->agree();
        $this->api->settingsChanged(new SettingsChangedEvent(['promises'],['promises'=>true],['promises'=>false]));
        $this->check(!isset($this->saved['promises_v1']) && $this->post('agreement')['status'] !== 'ask', 'stale settings');
        $this->fresh();
        $this->agree();
        $this->choose('task',0);
        $this->check($this->api->desk->attempts === 0, 'task declined');
        $this->api->desk->reject = true;
        $this->check($this->choose('task')['status'] === 'task_refused','ignored task rejection');
        foreach (['ok','edited','stale'] as $scenario) {
            $this->fresh();
            $this->agree();
            $preTask = $this->saved;
            $this->check($this->choose('task')['status'] === 'task_saved','durable task consent');
            $desk = $this->api->desk;
            $this->check($this->post('task')['status'] !== 'ask' && $desk->attempts === 1,'duplicate durable task');
            $taskKey = array_key_first($desk->rows);
            if ($scenario === 'edited') {
                $desk->rows[$taskKey]['revision'] = 2;
            }
            $desk->stale = $scenario === 'stale';
            $this->event += self::DAY;
            $reply = $this->choose('follow_up');
            $this->check($reply['status'] === 'door_note' && ($reply['task'] === 'completed') === ($scenario === 'ok'), 'accurate receipt ' . $scenario);
            $this->check($desk->completed === ($scenario === 'ok' ? [$taskKey] : []), 'task ownership');
            $this->saved = $preTask; // Tasks survive rewind. Do not adopt, repeat, or complete one without the saved link.
            $this->scope['session_id'] = 'earlier';
            $this->check($this->choose('task')['status'] === 'task_refused' && $desk->attempts === 1, 'rewound task duplicate');
        }
        echo $this->checks . " promise checks passed", PHP_EOL;
    }
}
(new PromiseProof('exercise'))->exercise();
