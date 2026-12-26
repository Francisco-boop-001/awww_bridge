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
        $this->witness($scope);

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

        $markerOne = str_repeat('a', 32);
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

        $department = new DepartmentOverview(new HostContext(self::ID, '0.2.0-beta.2', []));
        $departmentScope = ['playthroughId' => self::PLAYTHROUGH, 'sessionId' => self::FIRST_LOAD, 'characterId' => null];
        $unselected = $department->overview($departmentScope);
        self::assertSame([], $unselected['items']);
        self::assertStringContainsString('4', $unselected['summary']);
        self::assertStringNotContainsString('Fixture', $unselected['summary']);
        self::assertStringNotContainsString('FF', $unselected['summary']);
        $selected = $department->overview(['characterId' => $modded] + $departmentScope);
        self::assertCount(1, $selected['items']);
        self::assertSame($modded, $selected['items'][0]['characterId']);

        $this->observeTurn($scope, '00013483', redirect: 'FE001801');
        self::assertSame([], $this->prompt($modded), 'A native listener redirect cannot gain recall for the new target.');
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
            $body = ['form_id' => $runtimeOne['form_id'], 'challenge' => strtoupper($challenge), 'marker' => strtoupper($markerOne)];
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
        self::assertSame('save_witness_pending', $this->dispatch('GET', 'journal', [], $newScope)->body['reason']);
        $this->witness($newScope, $vanillaPost['event_key'] . $moddedPost['event_key']);
        self::assertCount(2, $this->response('GET', 'journal', [], $newScope)['items']);
        $oldRecordedId = $this->assertReceipt('duplicate', $this->dispatch('POST', 'touch', $vanillaPost, $newScope));
        self::assertSame($stableId, $oldRecordedId);
        $this->assertReceipt('recorded', $this->dispatch('POST', 'touch', ['event_key' => str_repeat('f', 32)] + $runtimeOne, $newScope));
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

    public function testEqualTickSavesAdmitOnlyTheirOwnSceneKeys(): void
    {
        $actor = $this->registerVanilla();
        $firstScope = ['playthrough_id' => self::PLAYTHROUGH, 'session_id' => self::FIRST_LOAD];
        $this->save(2000);
        $before = $this->scene(0x00013483, 'a');
        $after = $this->scene(0x00013483, 'b');
        $after['report'] = str_replace(['gentle=10', 'boops=0'], ['gentle=0', 'boops=6'], $after['report']);
        self::assertSame('save_witness_pending', $this->dispatch('POST', 'touch', $before, $firstScope)->body['reason']);
        $this->witness($firstScope);

        $idA = $this->assertReceipt('recorded', $this->dispatch('POST', 'touch', $before, $firstScope));
        $this->save(2000);
        $idB = $this->assertReceipt('recorded', $this->dispatch('POST', 'touch', $after, $firstScope));
        $this->save(2000);
        $reader = new CoreService(self::ID);
        self::assertSame([$idB => 2000, $idA => 2000], array_column($reader->events()->recent([AwwwBridgePlugin::EVENT_TYPE]), 'gamets', 'eventId'));

        $scopeA = $this->reload(self::RESTORED_LOAD, 2000);
        self::assertSame(409, $this->dispatch('POST', 'timeline', ['keys' => $before['event_key']], $firstScope)->status);
        $this->observeTurn($scopeA, '00013483', 2000);
        self::assertSame([], $this->prompt($actor, gamets: 2000), 'Do not expose history while the loaded save has no witness.');
        $this->witness($scopeA, strtoupper($before['event_key']) . $before['event_key']);
        $this->witness($scopeA, $before['event_key'] . $after['event_key']);
        $aItems = $this->response('GET', 'journal', [], $scopeA)['items'];
        self::assertCount(1, $aItems);
        self::assertStringContainsString('gentle head pats', $aItems[0]['detail']);
        $department = new DepartmentOverview(new HostContext(self::ID, '0.2.0-beta.2', []));
        $overview = $department->overview(['playthroughId' => self::PLAYTHROUGH, 'sessionId' => self::RESTORED_LOAD, 'characterId' => $actor]);
        self::assertCount(1, $overview['items']);
        $this->observeTurn($scopeA, '00013483', 2000);
        $promptA = json_encode($this->prompt($actor, gamets: 2000), JSON_THROW_ON_ERROR);
        self::assertStringContainsString('gentle head pats', $promptA);
        self::assertStringNotContainsString('boops', $promptA);
        self::assertSame('receipt_outside_save', $this->dispatch('POST', 'touch', $after, $scopeA)->body['reason']);
        self::assertSame($idA, $this->assertReceipt('duplicate', $this->dispatch('POST', 'touch', $before, $scopeA)));

        $branch = $this->scene(0x00013483, 'c');
        $branch['report'] = str_replace(['gentle=10', 'pokes=0'], ['gentle=0', 'pokes=7'], $branch['report']);
        $this->assertReceipt('recorded', $this->dispatch('POST', 'touch', $branch, $scopeA));
        $scopeB = $this->reload('a5da307e-9be0-4641-bb97-f41103314b94', 2000);
        $this->witness($scopeB, $before['event_key'] . $after['event_key']);
        self::assertCount(2, $this->response('GET', 'journal', [], $scopeB)['items']);
        $this->observeTurn($scopeB, '00013483', 2000);
        $promptB = json_encode($this->prompt($actor, gamets: 2000), JSON_THROW_ON_ERROR);
        self::assertStringContainsString('6 nose boops', $promptB);
        self::assertStringNotContainsString('pokes', $promptB);
        self::assertSame($idB, $this->assertReceipt('duplicate', $this->dispatch('POST', 'touch', $after, $scopeB)));
        self::assertSame('receipt_outside_save', $this->dispatch('POST', 'touch', $branch, $scopeB)->body['reason']);
    }

    public function testDuplicateAcknowledgementRequiresAnExistingMatchingReceipt(): void
    {
        $this->registerVanilla();
        $this->save(1000);
        $scope = ['playthrough_id' => self::PLAYTHROUGH, 'session_id' => self::FIRST_LOAD];
        $oversize = implode('', array_map(static fn (int $key): string => sprintf('%032x', $key), range(1, 113)));
        self::assertSame(400, $this->dispatch('POST', 'timeline', ['keys' => $oversize], $scope)->status);
        self::assertSame(400, $this->dispatch('POST', 'timeline', ['keys' => str_repeat('g', 32)], $scope)->status);
        $this->witness($scope);
        $scene = $this->scene(0x00013483, 'd');
        $id = $this->assertReceipt('recorded', $this->dispatch('POST', 'touch', ['event_key' => strtoupper($scene['event_key'])] + $scene, $scope));
        self::assertSame($id, $this->assertReceipt('duplicate', $this->dispatch('POST', 'touch', $scene, $scope)));
        $conflict = $this->dispatch('POST', 'touch', ['seconds' => 18] + $scene, $scope);
        self::assertSame(409, $conflict->status);
        self::assertSame('event_key_conflict', $conflict->body['reason']);

        $reader = new CoreService(self::ID);
        $reader->events()->delete([$id]);
        $retry = $this->dispatch('POST', 'touch', $scene, $scope);
        self::assertSame(409, $retry->status);
        self::assertSame('receipt_unavailable', $retry->body['reason']);
        self::assertArrayNotHasKey('event_id', $retry->body);
        self::assertSame([], $reader->events()->recent([AwwwBridgePlugin::EVENT_TYPE]));
    }

    public function testGameJournalActorIndexIncludesVerifiedActorsOutsideItsCards(): void
    {
        $first = $this->registerVanilla();
        $other = Npc::registerActor(15, 'Quiet Stable Actor', 'skyrim.esm', '00013484', null, null, null, null, null)['character_id'];
        $this->save(1000);
        $scope = ['playthrough_id' => self::PLAYTHROUGH, 'session_id' => self::FIRST_LOAD];
        $this->witness($scope);
        $this->assertReceipt('recorded', $this->dispatch('POST', 'touch', $this->scene(0x00013484, 'f'), $scope));
        for ($n = 1; $n <= 12; $n++) {
            $scene = ['event_key' => sprintf('%032x', $n)] + $this->scene(0x00013483, 'a');
            $this->assertReceipt('recorded', $this->dispatch('POST', 'touch', $scene, $scope));
        }

        $journal = $this->response('GET', 'journal', [], $scope);
        self::assertCount(12, $journal['items']);
        self::assertSame([$first], array_values(array_unique(array_column($journal['items'], 'characterId'))));
        self::assertSame([$first, $other], array_column($journal['actors'], 'characterId'));
        $quiet = $this->response('GET', 'journal', [], $scope, ['characterId' => (string) $other]);
        self::assertSame([$other], array_column($quiet['items'], 'characterId'));
    }

    public function testDiscardedSameTickRowsCannotCrowdOutSavedScenesOrReopenOldKeys(): void
    {
        $actor = $this->registerVanilla();
        $this->save(2000);
        $scope = ['playthrough_id' => self::PLAYTHROUGH, 'session_id' => self::FIRST_LOAD];
        $this->witness($scope);
        $before = $this->scene(0x00013483, 'a');
        $firstId = $this->assertReceipt('recorded', $this->dispatch('POST', 'touch', $before, $scope));
        $this->save(2000);
        $discarded = $this->scene(0x00013483, 'b');
        $discarded['report'] = str_replace(['gentle=10', 'boops=0'], ['gentle=0', 'boops=6'], $discarded['report']);
        $discardedId = $this->assertReceipt('recorded', $this->dispatch('POST', 'touch', $discarded, $scope));
        for ($n = 1; $n <= 257; $n++) {
            $scene = ['event_key' => sprintf('%032x', $n)] + $discarded;
            $this->assertReceipt('recorded', $this->dispatch('POST', 'touch', $scene, $scope));
        }

        $reader = new CoreService(self::ID);
        $recent = $reader->events()->recent([AwwwBridgePlugin::EVENT_TYPE], 100);
        self::assertCount(100, $recent);
        self::assertNotContains($firstId, array_column($recent, 'eventId'));
        self::assertSame('receipt_outside_save', $this->dispatch('POST', 'touch', $discarded, $scope)->body['reason']);

        $loaded = $this->reload(self::RESTORED_LOAD, 2000);
        $this->witness($loaded, $before['event_key']);
        self::assertCount(100, $reader->events()->recent([AwwwBridgePlugin::EVENT_TYPE], 100));
        $journal = $this->response('GET', 'journal', [], $loaded);
        self::assertCount(1, $journal['items']);
        self::assertStringContainsString('gentle head pats', $journal['items'][0]['detail']);
        $department = new DepartmentOverview(new HostContext(self::ID, '0.2.0-beta.2', []));
        $overview = $department->overview(['playthroughId' => self::PLAYTHROUGH, 'sessionId' => self::RESTORED_LOAD, 'characterId' => $actor]);
        self::assertCount(1, $overview['items']);
        $this->observeTurn($loaded, '00013483', 2000);
        $prompt = json_encode($this->prompt($actor, gamets: 2000), JSON_THROW_ON_ERROR);
        self::assertStringContainsString('gentle head pats', $prompt);
        self::assertStringNotContainsString('boops', $prompt);
        self::assertSame($firstId, $this->assertReceipt('duplicate', $this->dispatch('POST', 'touch', $before, $loaded)));

        $reader->events()->delete([$firstId, $discardedId]);
        self::assertSame('receipt_unavailable', $this->dispatch('POST', 'touch', $before, $loaded)->body['reason']);
        self::assertSame('receipt_outside_save', $this->dispatch('POST', 'touch', $discarded, $loaded)->body['reason']);
        self::assertSame([], $this->response('GET', 'journal', [], $loaded)['items']);
        self::assertSame(257, (int) $this->schema->connection->fetchOne(
            'SELECT count(*) FROM core_context_event WHERE playthrough_id = ? AND event_type = ?',
            [self::PLAYTHROUGH, AwwwBridgePlugin::EVENT_TYPE]
        ));
    }

    public function testUnavailableLegacyKeyCannotBeRecreated(): void
    {
        $actor = $this->registerVanilla();
        $this->save(1000);
        $scope = ['playthrough_id' => self::PLAYTHROUGH, 'session_id' => self::FIRST_LOAD];
        $old = $this->scene(0x00013483, 'e');
        $legacy = (new HostContext(self::ID, '0.2.0-beta.1', []))->saveStore();
        $legacy->set('recent_event_keys', [$old['event_key'] => ['eventId' => 99999]]);
        $reader = new CoreService(self::ID);
        $surviving = ['event_key' => str_repeat('c', 32)] + $old;
        $scene = AwwwBridge\SceneReport::parse($surviving['report']);
        self::assertNotNull($scene);
        $nativeId = $reader->recordEvent(AwwwBridgePlugin::EVENT_NAME, [$actor], ['subject'], [
            'text' => 'An Awww! scene was recorded.', 'event_key' => $surviving['event_key'],
            'form_id' => '00013483', 'actor_ref' => 'skyrim.esm:00013483', 'label' => 'Fixture Vanilla',
            'end' => $scene['end'], 'seconds' => 8, 'counts' => AwwwBridge\SceneReport::encodeCounts($scene['counts']),
        ]);
        $this->witness($scope, $surviving['event_key']);

        $retry = $this->dispatch('POST', 'touch', $old, $scope);
        self::assertSame(409, $retry->status);
        self::assertSame('receipt_outside_save', $retry->body['reason']);
        self::assertSame('receipt_unavailable', $this->dispatch('POST', 'touch', $surviving, $scope)->body['reason']);
        self::assertSame([], $this->response('GET', 'journal', [], $scope)['items']);
        $this->observeTurn($scope, '00013483', 1000);
        self::assertSame([], $this->prompt($actor, gamets: 1000));
        self::assertSame([$nativeId], array_column($reader->events()->recent([AwwwBridgePlugin::EVENT_TYPE]), 'eventId'));
    }

    public function testReceiptAndWitnessRollBackTogetherWhenIndexWriteFails(): void
    {
        $this->registerVanilla();
        $this->save(1000);
        $scope = ['playthrough_id' => self::PLAYTHROUGH, 'session_id' => self::FIRST_LOAD];
        $this->witness($scope);
        $connection = $this->schema->connection;
        $connection->executeStatement(<<<'SQL'
            CREATE FUNCTION reject_fixture_receipt_index() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF NEW.plugin_id = 'awww-bridge' AND NEW.store_key LIKE 'receipt.%' THEN
                    RAISE EXCEPTION 'Synthetic receipt index write failure';
                END IF;
                RETURN NEW;
            END;
            $$
            SQL);
        $connection->executeStatement(
            'CREATE TRIGGER reject_fixture_receipt_key BEFORE INSERT ON core_plugin_store
             FOR EACH ROW EXECUTE FUNCTION reject_fixture_receipt_index()'
        );
        $scene = $this->scene(0x00013483, 'a');
        try {
            $failed = $this->dispatch('POST', 'touch', $scene, $scope);
            self::assertSame(500, $failed->status);
            self::assertSame('receipt_write_failed', $failed->body['reason']);
            self::assertSame([], (new CoreService(self::ID))->events()->recent([AwwwBridgePlugin::EVENT_TYPE]));
            self::assertSame([], $this->response('GET', 'journal', [], $scope)['items']);
        } finally {
            $connection->executeStatement('DROP TRIGGER reject_fixture_receipt_key ON core_plugin_store');
        }
        $id = $this->assertReceipt('recorded', $this->dispatch('POST', 'touch', $scene, $scope));
        self::assertSame($id, $this->assertReceipt('duplicate', $this->dispatch('POST', 'touch', $scene, $scope)));
    }

    private function registerVanilla(): int
    {
        GameFile::synchronizeLoadOrder([[
            'canonical_name' => 'skyrim.esm', 'reported_name' => 'Skyrim.esm', 'is_light' => false,
            'compile_index' => 0, 'small_file_compile_index' => 0, 'partial_index' => 0, 'formid_prefix' => '00',
        ]], new DateTimeImmutable('now'));

        return Npc::registerActor(10, 'Fixture Vanilla', 'skyrim.esm', '00013483', null, null, null, null, null)['character_id'];
    }

    private function reload(string $session, int $gamets): array
    {
        $this->saves->restoreLoad(SaveSignal::fromArray([
            'type' => SaveSignal::SAVE_LOADED, 'playthrough_id' => self::PLAYTHROUGH,
            'session_id' => $session, 'gamets' => $gamets,
        ], SaveSignal::SAVE_LOADED));

        return ['playthrough_id' => self::PLAYTHROUGH, 'session_id' => $session];
    }

    private function witness(array $scope, string $keys = ''): void
    {
        self::assertSame('witnessed', $this->response('POST', 'timeline', ['keys' => $keys], $scope)['status']);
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

    private function observeTurn(array $scope, string $rid, int $gamets = 3000, ?string $redirect = null): void
    {
        $request = new DialogueRequestPayload($scope + [
            'type' => 'dialogue.request', 'chain_id' => 'fixture-turn', 'gamets' => $gamets,
            'routing' => ['target_mode' => 'direct', 'listener_rid' => $rid],
            'actors' => ['present' => $redirect === null ? [] : [['rid' => $redirect, 'name' => 'Fixture redirect']]],
            'dialogue' => ['input_mode' => 'standard', 'speaker_rid' => '00000014'],
        ]);
        $this->host->filter(Hooks::DIALOGUE_REQUEST_RECEIVED, $redirect === null ? $request : $request->withListener($redirect));
    }

    private function prompt(int $actorId, string $turnKind = TurnKind::PLAYER, int $gamets = 3000): array
    {
        $payload = new ContextSectionsPayload(self::PLAYTHROUGH, $actorId, $gamets, 'fixture-turn', [], turnKind: $turnKind);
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
