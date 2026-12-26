<?php
declare(strict_types=1);

use AwwwBridge\AwwwBridgePlugin;
use AwwwBridge\DepartmentOverview;
use AwwwBridge\FfProof;
use Chim\Core\Entities\System\GameFile;
use Chim\Core\Entities\System\Npc;
use Chim\Managers\MessageHandler\MessageHandler;
use Chim\Managers\PluginManager\Api\Core\CoreService;
use Chim\Managers\PluginManager\Api\Hooks;
use Chim\Managers\PluginManager\Api\Payload\ApiResponse;
use Chim\Managers\PluginManager\Api\Payload\ContextSectionsPayload;
use Chim\Managers\PluginManager\Api\Payload\DialogueRequestPayload;
use Chim\Managers\PluginManager\Api\TurnKind;
use Chim\Managers\PluginManager\GameBridge;
use Chim\Managers\PluginManager\HostContext;
use Chim\Managers\PluginManager\ManifestReader;
use Chim\Managers\PluginManager\PluginFailures;
use Chim\Managers\PluginManager\PluginHost;
use Chim\Managers\PluginManager\PluginRegistry;
use Chim\Managers\SaveState\SaveSignal;
use Chim\Managers\SaveState\SaveStateManager;
use Chim\Tests\MessageHandler\Support\FakeMessageNotifier;
use Chim\Tests\SaveState\Support\PostgresTestSchema;
use PHPUnit\Framework\TestCase;

/** Uses the pinned core and its isolated schema fixture. No game, notify server or provider. */
final class NativePostgresTest extends TestCase
{
    private const ID = 'awww-bridge';
    private const PLAYTHROUGH = '43012864-2407-4630-9589-9823f9dde261';
    private const FIRST_LOAD = '59cb0e0b-5775-42fb-8252-30e7ae2cedb6';
    private const RESTORED_LOAD = '3dd43b88-683f-452b-9a7d-6290ae679658';
    private ?PostgresTestSchema $schema = null;
    private PluginHost $host;
    private SaveStateManager $saves;
    private array $pluginFailures = [];

    protected function setUp(): void
    {
        $this->schema = PostgresTestSchema::create();
        $phpFolder = getenv('AWWW_CHIM4_FIXTURE_PLUGIN') ?: dirname(__DIR__) . '/CHIM/Plugins/' . self::ID;
        $manifest = (new ManifestReader())->read($phpFolder);
        $registry = PluginRegistry::build([$manifest], [], dirname($phpFolder));
        $owner = $this;
        $failures = new class ($owner) implements PluginFailures {
            public function __construct(private readonly NativePostgresTest $owner)
            {
            }

            public function record(string $id, string $error): bool
            {
                $this->owner->recordFailure($id, $error);
                return false;
            }
        };
        $this->host = new PluginHost($registry, dirname($phpFolder), $failures);
        PluginHost::setShared($this->host);
        $messages = new MessageHandler(new FakeMessageNotifier(), 600, 65536, static fn () => new DateTimeImmutable('now'));
        $this->saves = new SaveStateManager($messages, 3);
    }

    protected function tearDown(): void
    {
        PluginHost::setShared(null);
        $this->schema?->drop();
    }

    public function recordFailure(string $id, string $error): void
    {
        $this->pluginFailures[] = "$id: $error";
    }

    public function testReceiptsRecallAndRewindUseTheRealNativeHost(): void
    {
        GameFile::synchronizeLoadOrder([
            [
                'canonical_name' => 'skyrim.esm', 'reported_name' => 'Skyrim.esm', 'is_light' => false,
                'compile_index' => 0, 'small_file_compile_index' => 0, 'partial_index' => 0, 'formid_prefix' => '00',
            ],
            [
                'canonical_name' => 'fixture.esl', 'reported_name' => 'Fixture.esl', 'is_light' => true,
                'compile_index' => 254, 'small_file_compile_index' => 1, 'partial_index' => 65025, 'formid_prefix' => 'FE001',
            ],
        ], new DateTimeImmutable('now'));
        $vanilla = Npc::registerActor(10, 'Fixture Vanilla', 'skyrim.esm', '00013483', null, null, null, null, null)['character_id'];
        $modded = Npc::registerActor(10, 'Fixture Light NPC', 'fixture.esl', '00000801', null, null, null, null, null)['character_id'];
        $ffOne = Npc::registerRuntimeActor(10, 'Fixture Runtime One', 'FF000D21', null, null, null, null, null, null, null)['character_id'];
        $ffTwo = Npc::registerRuntimeActor(10, 'Fixture Runtime Two', 'FF000D22', null, null, null, null, null, null, null)['character_id'];
        $this->save(1000);
        $scope = ['playthrough_id' => self::PLAYTHROUGH, 'session_id' => self::FIRST_LOAD];
        self::assertSame($scope, GameBridge::session());

        $vanillaPost = $this->scene(0x00013483, 'a');
        $moddedPost = $this->scene(0xFE001801 - 4294967296, 'b');
        $this->assertReceipt('recorded', $this->dispatch('POST', 'touch', $vanillaPost, $scope));
        $this->assertReceipt('recorded', $this->dispatch('POST', 'touch', $moddedPost, $scope));
        $stableEvent = $this->dispatch('POST', 'touch', $vanillaPost, $scope);
        $stableId = $this->assertReceipt('duplicate', $stableEvent);
        $conflict = ['event_key' => $vanillaPost['event_key']] + $moddedPost;
        self::assertSame(409, $this->dispatch('POST', 'touch', $conflict, $scope)->status, 'A key cannot acknowledge a scene for a second actor.');
        $this->save(2000);
        $this->save(3000);

        $markerOne = str_repeat('1', 32);
        $markerTwo = str_repeat('2', 32);
        $runtimeOne = $this->scene(0xFF000D21 - 4294967296, 'c', $markerOne);
        $runtimeTwo = $this->scene(0xFF000D22 - 4294967296, 'd', $markerTwo);
        self::assertSame(400, $this->dispatch('POST', 'touch', ['marker' => str_repeat('0', 32)] + $runtimeOne, $scope)->status);
        $this->assertReceipt('recorded', $this->dispatch('POST', 'touch', $runtimeOne, $scope));
        $this->assertReceipt('recorded', $this->dispatch('POST', 'touch', $runtimeTwo, $scope));
        $changedInstance = ['marker' => $markerTwo] + $runtimeOne;
        self::assertSame(409, $this->dispatch('POST', 'touch', $changedInstance, $scope)->status);

        $reader = new CoreService(self::ID);
        $rows = $reader->events()->recent([AwwwBridgePlugin::EVENT_TYPE]);
        $expected = ['00013483' => $vanilla, 'FE001801' => $modded, 'FF000D21' => $ffOne, 'FF000D22' => $ffTwo];
        self::assertCount(4, $rows);
        foreach ($rows as $row) {
            $rid = $row['payload']['form_id'];
            self::assertArrayHasKey($rid, $expected);
            self::assertSame($expected[$rid], $row['charactersPresent'][0]['character_id'] ?? null);
            self::assertSame('subject', $row['charactersPresent'][0]['role'] ?? null);
            self::assertSame('An Awww! scene was recorded.', $row['payload']['text']);
            self::assertStringNotContainsString('fixture-relationship', json_encode($row['payload'], JSON_THROW_ON_ERROR));
            unset($expected[$rid]);
        }
        self::assertSame([], $expected);
        self::assertSame(403, $this->dispatch('GET', 'journal')->status);
        $journal = $this->response('GET', 'journal', [], $scope);
        self::assertCount(4, $journal['items']);
        $ffJournal = $this->response('GET', 'journal', [], $scope, ['characterId' => (string) $ffOne]);
        self::assertSame([], $ffJournal['items']);
        $modJournal = $this->response('GET', 'journal', [], $scope, ['characterId' => (string) $modded]);
        self::assertCount(1, $modJournal['items']);
        self::assertStringContainsString('Fixture Light NPC', $modJournal['items'][0]['title']);

        $department = new DepartmentOverview(new HostContext(self::ID, '0.2.0-beta.1', []));
        $departmentScope = ['playthroughId' => self::PLAYTHROUGH, 'sessionId' => self::FIRST_LOAD, 'characterId' => null];
        $unselected = $department->overview($departmentScope);
        self::assertSame([], $unselected['items']);
        self::assertStringContainsString('4', $unselected['summary']);
        self::assertStringNotContainsString('Fixture', $unselected['summary']);
        self::assertStringNotContainsString('FF', $unselected['summary']);
        $selected = $department->overview(['characterId' => $modded] + $departmentScope);
        self::assertCount(1, $selected['items']);
        self::assertSame($modded, $selected['items'][0]['characterId']);

        $this->observeTurn($scope, '00013483');
        self::assertSame([], $this->prompt($modded), 'Retargeting after admission cannot reveal the original actor’s history.');
        $this->observeTurn($scope, '00013483');
        $sections = $this->prompt($vanilla);
        self::assertCount(1, $sections);
        self::assertStringContainsString('gentle head pats', $sections[0]['lines'][0]);
        self::assertSame([], $this->prompt($vanilla), 'The same admission cannot replay the prompt.');
        $this->observeTurn($scope, '00013483');
        self::assertSame([], $this->prompt($vanilla, TurnKind::NARRATOR));

        $proof = new FfProof(lifetimeSeconds: 2);
        $challenge = $proof->begin(self::PLAYTHROUGH, self::FIRST_LOAD, 'FF000D21', $ffOne);
        self::assertNotNull($challenge);
        try {
            $body = ['form_id' => $runtimeOne['form_id'], 'challenge' => $challenge, 'marker' => $markerOne];
            $bad = ['form_id' => $runtimeTwo['form_id'], 'marker' => $markerTwo] + $body;
            self::assertSame(409, $this->dispatch('POST', 'proof', $bad, $scope)->status);
            self::assertSame('proven', $this->response('POST', 'proof', $body, $scope)['status']);
            self::assertSame($markerOne, $proof->take($challenge, self::PLAYTHROUGH, self::FIRST_LOAD, 'FF000D21', $ffOne));
            self::assertSame(409, $this->dispatch('POST', 'proof', $body, $scope)->status);
        } finally {
            $proof->cancel($challenge);
        }

        $signal = SaveSignal::fromArray([
            'type' => SaveSignal::SAVE_LOADED, 'playthrough_id' => self::PLAYTHROUGH,
            'session_id' => self::RESTORED_LOAD, 'gamets' => 2000,
        ], SaveSignal::SAVE_LOADED);
        $this->saves->restoreLoad($signal);
        $newScope = ['playthrough_id' => self::PLAYTHROUGH, 'session_id' => self::RESTORED_LOAD];
        self::assertSame($newScope, GameBridge::session());
        self::assertSame(409, $this->dispatch('POST', 'touch', $runtimeOne, $scope)->status);
        self::assertSame(409, $this->dispatch('GET', 'journal', [], $scope)->status);
        self::assertCount(2, $this->response('GET', 'journal', [], $newScope)['items']);
        $oldRecordedId = $this->assertReceipt('duplicate', $this->dispatch('POST', 'touch', $vanillaPost, $newScope));
        self::assertSame($stableId, $oldRecordedId);
        $this->assertReceipt('recorded', $this->dispatch('POST', 'touch', $runtimeOne, $newScope));
        self::assertCount(3, $this->response('GET', 'journal', [], $newScope)['items']);
        self::assertSame([], $department->overview(['characterId' => $modded] + $departmentScope)['items']);

        $this->schema->connection->update('core_game_files', [
            'canonical_name' => 'replacement.esl', 'reported_name' => 'Replacement.esl',
        ], ['canonical_name' => 'fixture.esl']);
        $this->schema->connection->update('core_npc_actor', ['plugin' => 'replacement.esl'], ['character_id' => $modded]);
        self::assertSame($modded, $reader->npcs()->byRid('FE001801')['characterId']);
        self::assertSame(409, $this->dispatch('POST', 'touch', $moddedPost, $newScope)->status, 'A reused canonical actor link cannot acknowledge the earlier touch.');
        $remappedJournal = $this->response('GET', 'journal', [], $newScope, ['characterId' => (string) $modded]);
        self::assertSame([], $remappedJournal['items'], 'The original local plugin reference must survive profile and runtime alias reuse.');
        $this->observeTurn($newScope, 'FE001801');
        self::assertSame([], $this->prompt($modded));
        self::assertSame([], $this->pluginFailures);
    }

    private function save(int $gamets): void
    {
        $this->saves->recordSave(SaveSignal::fromArray([
            'type' => SaveSignal::SAVE_CREATED, 'playthrough_id' => self::PLAYTHROUGH,
            'gamets' => $gamets, 'session_id' => self::FIRST_LOAD,
        ], SaveSignal::SAVE_CREATED));
    }

    private function scene(int $formId, string $key, string $marker = ''): array
    {
        return [
            'form_id' => $formId, 'seconds' => 8, 'event_key' => str_repeat($key, 32), 'marker' => $marker,
            'report' => 'v=1;end=left;mood=bashful;rel=fixture-relationship;gentle=10;rough=0;kisses=0;french=0;pecks=0;pokes=0;pinches=0;boops=0;flicks=0;chin=0;lap=0;asleep=0',
        ];
    }

    private function observeTurn(array $scope, string $rid): void
    {
        $this->host->filter(Hooks::DIALOGUE_REQUEST_RECEIVED, new DialogueRequestPayload($scope + [
            'type' => 'dialogue.request', 'chain_id' => 'fixture-turn', 'gamets' => 3000,
            'routing' => ['target_mode' => 'direct', 'listener_rid' => $rid],
            'dialogue' => ['input_mode' => 'standard', 'speaker_rid' => '00000014'],
        ]));
    }

    private function prompt(int $actorId, string $turnKind = TurnKind::PLAYER): array
    {
        $payload = new ContextSectionsPayload(self::PLAYTHROUGH, $actorId, 3000, 'fixture-turn', [], turnKind: $turnKind);
        return $this->host->filter(Hooks::DIALOGUE_CONTEXT_SECTIONS, $payload)->pluginSections();
    }

    private function dispatch(string $method, string $path, array $data = [], ?array $scope = null, array $query = []): ApiResponse
    {
        $response = $this->host->handleRoute(self::ID, $method, $path, json_encode($data, JSON_THROW_ON_ERROR), $query, $scope);
        self::assertInstanceOf(ApiResponse::class, $response);
        return $response;
    }

    private function response(string $method, string $path, array $data, array $scope, array $query = []): array
    {
        $response = $this->dispatch($method, $path, $data, $scope, $query);
        self::assertSame(200, $response->status, json_encode($response->body, JSON_THROW_ON_ERROR));
        return $response->body;
    }

    private function assertReceipt(string $status, ApiResponse $response): int
    {
        self::assertSame(200, $response->status, json_encode($response->body, JSON_THROW_ON_ERROR));
        self::assertSame($status, $response->body['status']);
        self::assertIsInt($response->body['event_id']);
        self::assertGreaterThan(0, $response->body['event_id']);
        return $response->body['event_id'];
    }
}
