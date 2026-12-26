<?php

declare(strict_types=1);

use Chim\Core\DbManager\Database;
use Chim\Core\Entities\Base\AbstractConfigSetting;
use Chim\Core\Entities\Base\AbstractContextEvent;
use Chim\Core\Entities\Base\AbstractGameFile;
use Chim\Core\Entities\Base\AbstractNpc;
use Chim\Core\Entities\Base\AbstractNpcActor;
use Chim\Core\Entities\Base\AbstractPlaythrough;
use Chim\Core\Entities\Base\AbstractProfile;
use Chim\Managers\PluginManager\Api\GameService;
use Chim\Managers\PluginManager\Api\Hooks;
use Chim\Managers\PluginManager\Api\Payload\ContextSectionsPayload;
use Chim\Managers\PluginManager\Api\Payload\DialogueReplyCompletedEvent;
use Chim\Managers\PluginManager\Api\Payload\DialogueRequestPayload;
use Chim\Managers\PluginManager\Api\Payload\TurnRequestedPayload;
use Chim\Managers\PluginManager\Api\PluginContext;
use Chim\Managers\PluginManager\Api\PluginDatabase;
use Chim\Managers\PluginManager\Api\PluginStore;
use Chim\Managers\PluginManager\Api\LlmService;
use Chim\Managers\PluginManager\Api\SttService;
use Chim\Managers\PluginManager\Api\TtsService;
use Chim\Managers\PluginManager\Api\VisionService;
use Chim\Managers\PluginManager\HostContext;
use Chim\Managers\PluginManager\PluginEventQueue;
use Chim\Managers\PluginManager\PluginFailures;
use Chim\Managers\PluginManager\PluginHost;
use Chim\Managers\PluginManager\PluginRegistry;
use Chim\Managers\PluginManager\ManifestReader;
use Chim\Managers\PluginManager\Api\TurnKind;
use Chim\Managers\ReferenceResolver\ActorReferenceResolver;
use Chim\Managers\ReferenceResolver\RuntimeReferenceResolver;
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;

$project = getenv('AW_ESTRUS_PROJECT') ?: '';
$server = getenv('CHIM_PINNED_SERVER') ?: '';
$port = (int) (getenv('AW_ESTRUS_TEST_PORT') ?: '0');
$dbName = getenv('AW_ESTRUS_TEST_DB') ?: '';
$user = getenv('AW_ESTRUS_TEST_USER') ?: '';
$password = getenv('AW_ESTRUS_TEST_PASSWORD') ?: '';
if ($project === '' || $server === '' || $port < 1 || $dbName === '' || $user === '' || $password === '') {
    throw new RuntimeException('The private PostgreSQL test environment is incomplete.');
}
require $server . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php';

const PLAYTHROUGH = '11111111-1111-4111-8111-111111111111';
const SESSION = '22222222-2222-4222-8222-222222222222';
const NEXT_SESSION = '33333333-3333-4333-8333-333333333333';
const TURN = '44444444-4444-4444-8444-444444444444';
const TURN_TWO = '77777777-7777-4777-8777-777777777777';
const CHAIN = '55555555-5555-4555-8555-555555555555';
const OTHER_CHAIN = '66666666-6666-4666-8666-666666666666';
const PLUGIN = 'awww-estrus';

function check(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, 'Fixture assertion failed: '.$message.PHP_EOL);
        throw new RuntimeException($message);
    }
}
function encode(array $value): string
{
    return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
}
function responseBody(?object $response): array
{
    check($response !== null && property_exists($response, 'body') && is_array($response->body), 'Host route did not return an array response.');

    return $response->body;
}

final class HostProofFailures implements PluginFailures
{
    /** @var list<array{string, string}> */
    public array $items = [];
    public function record(string $id, string $error): bool
    {
        $this->items[] = [$id, $error];
        return count($this->items) >= 8;
    }
}
final class HostProofQueue implements PluginEventQueue
{
    /** @var list<array{string, string, array<string, mixed>}> */
    public array $items = [];
    public function push(string $pluginId, string $hook, array $payload): void
    {
        $this->items[] = [$pluginId, $hook, $payload];
    }
}
final class HostProofGame implements GameService
{
    /** @var list<array{name: string, payload: array<string, mixed>}> */
    public array $events = [];
    public function notify(string $text, array $options = []): bool { throw new LogicException('Unexpected game notification.'); }
    public function startTurn(int|string $speaker, string $instruction, array $options = []): string { throw new LogicException('Unexpected game turn start.'); }
    public function director(string $instruction, array $characterIds): ?string { throw new LogicException('Unexpected game director call.'); }
    public function runAction(int $actorCharacterId, string $action, ?int $targetCharacterId = null, float $value = 0.0, array $arguments = []): string { throw new LogicException('Unexpected game action.'); }
    public function sendModEvent(string $name, array $json = [], float $num = 0.0, array $options = []): bool
    {
        $this->events[] = ['name' => $name, 'payload' => $json];
        return true;
    }
    public function beginOverride(int $characterId, string $key, string $value, string $scopeId): bool { throw new LogicException('Unexpected game override.'); }
    public function endOverride(string $scopeId): bool { throw new LogicException('Unexpected game override.'); }
    public function say(int|string $speaker, string $text, array $options = []): bool { throw new LogicException('Unexpected game speech.'); }
    public function interrupt(int|string $target = 'all'): bool { throw new LogicException('Unexpected game interrupt.'); }
    public function giveLetter(int|string $from, string $recipient, string $title, string $body, array $options = []): bool { throw new LogicException('Unexpected game letter.'); }
}
/** Delegates native CHIM data access and replaces only the game transport with an offline recorder. */
final class HostProofContext implements PluginContext
{
    public function __construct(private readonly HostContext $inner, private readonly GameService $offlineGame) {}
    public function id(): string { return $this->inner->id(); }
    public function version(): string { return $this->inner->version(); }
    public function setting(string $name): mixed { return $this->inner->setting($name); }
    public function log(int $level, string $message): void { $this->inner->log($level, $message); }
    public function npcData(int $characterId): array { return $this->inner->npcData($characterId); }
    public function setNpcData(int $characterId, array $data): bool { return $this->inner->setNpcData($characterId, $data); }
    public function globalStore(): PluginStore { return $this->inner->globalStore(); }
    public function saveStore(): PluginStore { return $this->inner->saveStore(); }
    public function database(): PluginDatabase { return $this->inner->database(); }
    public function core(): Chim\Managers\PluginManager\Api\Core\CoreService { return $this->inner->core(); }
    public function llm(): LlmService { throw new LogicException('Provider access is disabled in this fixture.'); }
    public function game(): GameService { return $this->offlineGame; }
    public function tts(): TtsService { throw new LogicException('Provider access is disabled in this fixture.'); }
    public function stt(): SttService { throw new LogicException('Provider access is disabled in this fixture.'); }
    public function vision(): VisionService { throw new LogicException('Provider access is disabled in this fixture.'); }
    public function wakeWorker(string $name): bool { throw new LogicException('Worker wakeup is disabled in this fixture.'); }
    public function service(string $pluginId, string $name): ?object { return $this->inner->service($pluginId, $name); }
}

$config = ORMSetup::createAttributeMetadataConfiguration([$server . DIRECTORY_SEPARATOR . 'core' . DIRECTORY_SEPARATOR . 'entities' . DIRECTORY_SEPARATOR . 'base'], true);
$config->enableNativeLazyObjects(true);
$connection = DriverManager::getConnection([
    'driver' => 'pdo_pgsql', 'host' => '127.0.0.1', 'port' => $port, 'dbname' => $dbName,
    'user' => $user, 'password' => $password, 'sslmode' => 'disable',
], $config);
$entityManager = new EntityManager($connection, $config);
Database::bootWith($entityManager);
$metadata = array_map(
    static fn (string $class): object => $entityManager->getClassMetadata($class),
    [AbstractConfigSetting::class, \Chim\Core\Entities\Base\AbstractLocation::class, AbstractContextEvent::class, AbstractGameFile::class, AbstractNpc::class,
        AbstractNpcActor::class, AbstractPlaythrough::class, AbstractProfile::class]
);
(new SchemaTool($entityManager))->createSchema($metadata);

$connection->executeStatement('CREATE TABLE core_timeline_control (
    control_id smallint PRIMARY KEY CHECK (control_id = 1), control_revision bigint NOT NULL,
    updated_at timestamp without time zone NOT NULL
)');
$connection->executeStatement('INSERT INTO core_timeline_control VALUES (1, 0, CURRENT_TIMESTAMP)');
$connection->executeStatement('CREATE TABLE core_save_point (
    playthrough_id uuid NOT NULL, gamets bigint NOT NULL, created_at timestamp without time zone NOT NULL DEFAULT CURRENT_TIMESTAMP
)');
$connection->executeStatement('CREATE TABLE core_bgl_position (playthrough_id uuid NOT NULL, gamets bigint NOT NULL)');
$connection->executeStatement('CREATE TABLE core_npc_custom (character_id integer PRIMARY KEY, custom text NOT NULL)');
$connection->executeStatement('CREATE TABLE core_npc_task (
    task_id uuid PRIMARY KEY, playthrough_id uuid NOT NULL, character_id integer NOT NULL,
    format_version smallint NOT NULL DEFAULT 1, kind text NOT NULL, reminder_text text,
    destination_plugin text, destination_baseid text, authored_state text NOT NULL,
    revision bigint NOT NULL, created_at timestamp with time zone NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamp with time zone NOT NULL DEFAULT CURRENT_TIMESTAMP
)');
$connection->executeStatement('CREATE TABLE core_npc_task_progress (
    task_id uuid PRIMARY KEY, playthrough_id uuid NOT NULL, progress_seq bigserial NOT NULL,
    state text NOT NULL, definition_revision bigint NOT NULL,
    marked_at timestamp with time zone NOT NULL DEFAULT CURRENT_TIMESTAMP
)');
$connection->executeStatement('CREATE TABLE core_plugin_save_store (
    plugin_id text NOT NULL, playthrough_id uuid NOT NULL, store_key text NOT NULL, gamets bigint NOT NULL,
    value jsonb, updated_at timestamp with time zone NOT NULL,
    PRIMARY KEY (plugin_id, playthrough_id, store_key, gamets)
)');
$connection->executeStatement('CREATE SCHEMA plugin_awww_estrus');

$connection->insert('core_playthrough', [
    'playthrough_id' => PLAYTHROUGH, 'active' => true, 'last_saved_gamets' => null, 'last_loaded_gamets' => 0,
    'companion_comment_session' => SESSION, 'player_background' => '', 'player_speech_style' => '',
    'player_bio_known_by_all' => 'false', 'player_appearance' => '', 'background_revision' => 0,
    'character_name' => 'Synthetic Player', 'character_race' => 'NordRace', 'character_voice_type' => '',
    'last_location' => '', 'last_save_file' => '', 'last_played_at' => null, 'save_name' => null,
    'created_at' => '2026-12-05 00:00:00+00', 'updated_at' => '2026-12-05 00:00:00+00',
]);
$connection->insert('core_game_files', [
    'canonical_name' => 'Synthetic.esp', 'reported_name' => 'Synthetic.esp', 'is_light' => 'false',
    'compile_index' => 0, 'small_file_compile_index' => 0, 'partial_index' => 0, 'formid_prefix' => '00',
    'updated_at' => '2026-12-05 00:00:00',
]);
foreach ([71, 72] as $id) {
    $connection->insert('core_npc', [
        'character_id' => $id, 'canonical_name' => 'Synthetic Adult', 'created_gamets' => 1,
        'npc_favorite' => 0, 'lock_profile' => 0,
    ]);
}
$connection->insert('core_npc_actor', [
    'character_id' => 71, 'plugin' => 'Synthetic.esp', 'refid' => '00013483',
    'name' => 'Synthetic Adult', 'gender' => 'Female', 'race' => 'NordRace',
]);
$connection->insert('core_npc_actor', [
    'character_id' => 72, 'plugin' => '', 'refid' => 'FF00174A',
    'name' => 'Synthetic Adult', 'gender' => 'Female', 'race' => 'NordRace',
]);

$failures = new HostProofFailures();
$queue = new HostProofQueue();
$game = new HostProofGame();
$contexts = [];
$host = null;
$factory = static function (string $id, array $plugin) use (&$host, &$contexts, $game): PluginContext {
    $inner = new HostContext(
        $id, (string) $plugin['version'], ['promises'=>true]+(array) $plugin['settings'], (array) ($plugin['setting_types'] ?? []),
        (array) ($plugin['actions'] ?? []), (array) ($plugin['provides']['workers'] ?? []),
        static fn (string $providerId, string $name): ?object => $host?->service($id, $providerId, $name)
    );
    return $contexts[$id] = new HostProofContext($inner, $game);
};
$manifest = (new ManifestReader())->read($project . DIRECTORY_SEPARATOR . 'awww-estrus');
$consumer = (new ManifestReader())->read($project . '/tests/fixtures/questionable-decisions');
$registry = PluginRegistry::build([$manifest, $consumer], [], $project);
$host = new PluginHost($registry, $project, $failures, 50, $queue, $factory);
PluginHost::setShared($host);

$response = $host->handleRoute(PLUGIN, 'POST', 'pulse', '{}');
check($response !== null && $response->status === 403, 'Public pulse route was not refused.');
$wrongScope = responseBody($host->handleRoute(
    PLUGIN, 'POST', 'pulse',
    encode(['run' => 1, 'step' => 1, 'ref' => 0x13483, 'scene' => 'Estrus_Tentacle01_S41', 'count' => 1, 'mode' => 0]),
    [], ['playthrough_id' => PLAYTHROUGH, 'session_id' => NEXT_SESSION]
));
check($wrongScope['accepted'] === 0, 'A pulse from the wrong load session was accepted.');

// These rows belong only to the newly created synthetic database.
$gapKey = 'dialogue.unprompted.min_gap_seconds';
$policy = $contexts[PLUGIN]->core()->config();
check($policy->get($gapKey) === 30 && $policy->get('dialogue.unprompted.max_per_10_minutes') === 3,
    'The default CHIM speech policy differs from the source trace.');
$connection->insert('core_config_setting', ['config_key'=>$gapKey,'config_value'=>'10','updated_at'=>'2026-12-05 00:00:00+00']);
check($policy->get($gapKey) === 10, 'Could not read a customized game-wide speech gap.');

$stable = $contexts[PLUGIN]->core()->npcs()->byRid('00013483');
$dynamic = $contexts[PLUGIN]->core()->npcs()->byRid('FF00174A');
$stableResolution = RuntimeReferenceResolver::createDefault()->resolve(ActorReferenceResolver::REFERENCE_TYPE, '00013483');
check(($stable['characterId'] ?? null) === 71 && ($stable['isChild'] ?? null) === false && ($stable['isDead'] ?? null) === false,
    'Pinned CoreService byRid did not resolve the synthetic stable adult actor: ' . encode($stableResolution->toArray()));
check(($dynamic['characterId'] ?? null) === 72 && ($dynamic['isChild'] ?? null) === false && ($dynamic['isDead'] ?? null) === false,
    'Pinned CoreService byRid did not resolve the synthetic FF adult actor.');

$packet = ['run' => 1, 'step' => 1, 'ref' => 0x13483, 'scene' => 'Estrus_Tentacle01_S41', 'count' => 1, 'mode' => 0];
$offer = responseBody($host->handleRoute(PLUGIN, 'POST', 'pulse', encode($packet), [], ['playthrough_id' => PLAYTHROUGH, 'session_id' => SESSION]));
check($offer['accepted'] === 1 && $offer['ticket'] !== '' && $offer['kind'] !== '', 'Stable actor pulse did not produce an offer.');
$duplicate = responseBody($host->handleRoute(PLUGIN, 'POST', 'pulse', encode($packet), [], ['playthrough_id' => PLAYTHROUGH, 'session_id' => SESSION]));
check($duplicate['accepted'] === 1 && $duplicate['ticket'] === $offer['ticket'], 'Exact transport retry did not keep the same ticket.');
$substitute = $packet;
$substitute['step'] = 2;
$substitute['ref'] = -16771254;
check(responseBody($host->handleRoute(PLUGIN, 'POST', 'pulse', encode($substitute), [], ['playthrough_id' => PLAYTHROUGH, 'session_id' => SESSION]))['accepted'] === 0,
    'A same-run replacement actor took over the stable ledger row.');

$wrongTurn = new TurnRequestedPayload(TURN, PLAYTHROUGH, 'plugin.awww-estrus.' . $offer['kind'], 72, 'Synthetic Adult', 1, ['ticket' => $offer['ticket']]);
check(!$host->filter(Hooks::PLUGIN_TURN_REQUESTED, $wrongTurn)->isReady(), 'Same-name replacement NPC claimed the owner turn.');
$turn = new TurnRequestedPayload(TURN, PLAYTHROUGH, 'plugin.awww-estrus.' . $offer['kind'], 71, 'Synthetic Adult', 1, ['ticket' => $offer['ticket']]);
$turnAnswer = $host->filter(Hooks::PLUGIN_TURN_REQUESTED, $turn);
check($turnAnswer->isReady() && $turnAnswer->length === TurnRequestedPayload::SHORT && $turnAnswer->maxWords <= 14,
    'Stable owner turn was not admitted as a short line.');
check(!$host->filter(Hooks::PLUGIN_TURN_REQUESTED, $turn)->isReady(), 'The same offer was accepted twice.');

$connection->executeStatement('CREATE TABLE core_dialogue_request (
    request_id text PRIMARY KEY, chain_id text, request_payload jsonb, listener_rid text, listener_character_id integer,
    speaker_rid text, input_mode text, cancelled_at timestamp with time zone
)');
$gameScope = ['playthrough_id' => PLAYTHROUGH, 'session_id' => SESSION];
$admit = static fn(string $request,string $chain,int $actor,string $rid,array $extra = []) =>
    $connection->insert('core_dialogue_request',['request_id'=>$request,'chain_id'=>$chain,'request_payload'=>encode(
        $gameScope+['multichat'=>true,'routing'=>['target_mode'=>'direct']]+$extra),'listener_rid'=>$rid,'listener_character_id'=>$actor,
        'speaker_rid'=>'00000014','input_mode'=>'standard']);
$admit('initial',CHAIN,71,'00013483');
$request = new DialogueRequestPayload([
    'playthrough_id' => PLAYTHROUGH, 'session_id' => SESSION, 'chain_id' => CHAIN,
    'dialogue'=>['speaker_rid'=>'00000014','input_mode'=>'standard'], 'routing' => ['target_mode'=>'direct','listener_rid' => '00013483'],
]);
$host->filter(Hooks::DIALOGUE_REQUEST_RECEIVED, $request);
check($game->events === [], 'Stable placed actor incorrectly asked the game for FF proof.');
$wrongChain = new ContextSectionsPayload(PLAYTHROUGH, 71, 2, OTHER_CHAIN, [], 'Synthetic Adult');
check($host->filter(Hooks::DIALOGUE_CONTEXT_SECTIONS, $wrongChain)->pluginSections() === [], 'Private context crossed into another request chain.');
$wrongActor = new ContextSectionsPayload(PLAYTHROUGH, 72, 2, CHAIN, [], 'Synthetic Adult');
check($host->filter(Hooks::DIALOGUE_CONTEXT_SECTIONS, $wrongActor)->pluginSections() === [], 'Private context crossed to a same-name actor.');
$prompt = new ContextSectionsPayload(PLAYTHROUGH, 71, 2, CHAIN, [], 'Synthetic Adult');
$promptAnswer = $host->filter(Hooks::DIALOGUE_CONTEXT_SECTIONS, $prompt);
check(count($promptAnswer->pluginSections()) === 1, 'Stable actor did not receive the private context for its exact request chain.');
check($host->filter(Hooks::DIALOGUE_CONTEXT_SECTIONS, $prompt)->pluginSections() === [], 'Stable context offer was reused after delivery.');

$service = $host->service($consumer->id, PLUGIN, 'department');
check(is_object($service) && method_exists($service, 'overview'), 'Department service was not registered.');
$overview = $service->overview(['playthroughId' => PLAYTHROUGH, 'sessionId' => SESSION, 'characterId' => 71]);
check(isset($overview['version'], $overview['items']) && is_array($overview['items']), 'Department returned an invalid DTO.');
check($service->overview(['playthroughId' => PLAYTHROUGH, 'sessionId' => NEXT_SESSION, 'characterId' => 71])['items'] === [],
    'Department returned state for the wrong load session.');

$reply = new DialogueReplyCompletedEvent('synthetic-request', PLAYTHROUGH, null, 71, 'A short synthetic line.', [], 2, TurnKind::PLUGIN_TURN, TURN);
$host->defer(Hooks::DIALOGUE_REPLY_COMPLETED, $reply, PLUGIN);
check(count($queue->items) === 1 && $queue->items[0][0] === PLUGIN, 'Completed reply was not queued for its owner.');
[$owner, $hook, $payload] = $queue->items[0];
$delivery = $host->deliver($owner, $hook, DialogueReplyCompletedEvent::fromArray($payload));
check($delivery->value === 'delivered', 'Native deferred owner receipt did not deliver.');

// Generated text alone cannot advance the game playback counter.
$readStatus = static fn () => responseBody($host->handleRoute(PLUGIN, 'GET', 'status', '', [], $gameScope));
check($readStatus()['heard'] === 0 && $readStatus()['delivery'] === 'accepted', 'A generated line was counted as heard.');
$pace = responseBody($host->handleRoute(PLUGIN,'GET','pacing','',[],$gameScope));
check($pace['gap'] === $policy->get('dialogue.unprompted.min_gap_seconds') && $pace['cap'] === 3, 'Shared pacing policy unavailable.');
$sent = new \Chim\Managers\PluginManager\Api\Payload\TurnCompletedEvent(PLAYTHROUGH, TURN,'request','short',71,
    'plugin.awww-estrus.'.$offer['kind'],'spoken',null,'2026-12-01T00:00:00Z');
$host->deliver(PLUGIN, Hooks::PLUGIN_TURN_COMPLETED, $sent);
check($readStatus()['delivery'] === 'handoff' && $readStatus()['heard'] === 0, 'Handoff must not imply game delivery.');
$receipt = ['step'=>2, 'ticket'=>$offer['ticket'], 'turn'=>TURN, 'result'=>1, 'reason'=>''] + $packet;
foreach ([$receipt, array_reverse($receipt, true)] as $wire) {
    check(responseBody($host->handleRoute(PLUGIN, 'POST', 'pulse', encode($wire), [], $gameScope))['accepted'] === 1,
        'The game acknowledgement or exact retry was rejected.');
    check($readStatus()['heard'] === 1, 'A matching receipt must count once, including after JSONB reordered its fields.');
}
check(str_starts_with($service->overview(['playthroughId'=>PLAYTHROUGH,'sessionId'=>SESSION,'characterId'=>71])['items'][0]['detail'],
    '1 line delivered'), 'Department did not show exactly one played line.');

// The unselected Department tab receives a single party aggregate and no identity-bearing rows.
$connection->insert('core_context_event', [
    'playthrough_id'=>PLAYTHROUGH, 'event_type'=>'location', 'gamets'=>1, 'gametm'=>1,
    'recorded_at'=>'2026-12-05 00:00:00+00', 'updated_at'=>'2026-12-05 00:00:00+00',
    'characters_present'=>'[]', 'context_metadata'=>'{}', 'payload'=>'{}',
    'party'=>encode([['character_id'=>71, 'rid'=>'00013483'], ['character_id'=>72, 'rid'=>'FF00174A']]),
]);
$partyScope = ['playthroughId'=>PLAYTHROUGH,'sessionId'=>SESSION,'characterId'=>null];
$totals = $service->overview($partyScope);
check(count($totals['items']) === 1 && $totals['items'][0]['title'] === 'Party totals'
    && str_contains($totals['items'][0]['detail'], '1 active · 0 finished · 1 delivered')
    && !preg_match('/characterId|Synthetic|00013483|FF00174A/i', encode($totals)),
    'The optional consumer needs one anonymous current party aggregate. Actual ' . encode($totals));
check($service->overview(['playthroughId'=>PLAYTHROUGH,'sessionId'=>SESSION,'characterId'=>71])['items'][0]['characterId'] === 71,
    'Selecting the actor did not return that actor alone.');

$evidence = new \Awww\Estrus\Storage($contexts[PLUGIN]);
$rosterEvent = static function (int $tick, bool $synthetic, bool $member) use ($connection) {
    $connection->insert('core_context_event', [
        'playthrough_id'=>PLAYTHROUGH, 'event_type'=>$synthetic?'player.action':'location','gamets'=>$tick,'gametm'=>1,
        'recorded_at'=>'2026-12-05 00:00:00+00', 'updated_at'=>'2026-12-05 00:00:00+00',
        'characters_present'=>'[]', 'context_metadata'=>'{}', 'payload'=>$synthetic?'{"action":"interact"}':'{}',
        'party'=>$member ? encode([['character_id'=>71,'rid'=>'00013483']]) : '[]',
    ]);
};
$rosterEvent(2,true,false);
check($evidence->placed(0x13483) === 71, 'Synthetic Interact narration lost the party.');
$rosterEvent(3,false,false);
$rosterEvent(4,true,false);
check($evidence->placed(0x13483) === null, 'Party fallback skipped a real dismissal.');
$rosterEvent(5,false,true);
$observe = static fn (string $op, array $extra=[]) => responseBody($host->handleRoute(PLUGIN, 'POST','field',
    encode($extra+['op'=>$op, 'ref'=>0x13483,'run'=>1]), [], $gameScope));
$cell = ['cell'=>0x5167];
check($observe('begin',$cell)['ok']===1 && $observe('watch')['ok']===1 && $observe('stayed')['ok']===0, 'Signals lost distinction between intention and result.');
// A thread can disappear before the upstream mod reports how it ended.
$closed = ['step'=>3,'mode'=>4] + $packet;
$stopped = responseBody($host->handleRoute(PLUGIN, 'POST', 'pulse', encode($closed), [], $gameScope));
check($stopped['accepted'] === 1 && $stopped['ticket'] === '' && $readStatus()['phase'] === 'ended',
    'Exact OStim teardown must retire speech immediately.');
$finish = static fn (array $input, array $scope) => responseBody(
    $host->handleRoute(PLUGIN, 'POST', 'outcome', encode($input), [], $scope))['accepted'];
$verdict = ['run'=>1,'ref'=>0x13483,'mode'=>2];
check($finish($verdict, ['session_id'=>NEXT_SESSION]+$gameScope) === 0, 'A different load revised the result.');
check($finish(['run'=>2]+$verdict, $gameScope) === 0, 'A different run revised the result.');
check($finish(['ref'=>-16771254]+$verdict, $gameScope) === 0, 'A replacement actor revised the result.');
check($finish($verdict, $gameScope) === 1 && $finish(array_reverse($verdict, true), $gameScope) === 1,
    'The supported game route did not retain an idempotent late escape.');
check($finish(['mode'=>1]+$verdict, $gameScope) === 0, 'Conflicting evidence rewrote a committed escape.');
check(responseBody($host->handleRoute(PLUGIN, 'POST', 'pulse', encode($closed), [], $gameScope))['accepted'] === 1
    && $readStatus()['heard'] === 1, 'Replayed stop changed line accounting.');
$groupChain = 'cccccccc-cccc-4ccc-8ccc-cccccccccccc';
// The request hook sees a direct player line. Only the admitted request includes the multiplayer roster.
$host->filter(Hooks::DIALOGUE_REQUEST_RECEIVED, new DialogueRequestPayload($gameScope + [
    'chain_id'=>$groupChain, 'routing'=>['target_mode'=>'direct','listener_rid'=>'00013483'],
    'dialogue'=>['speaker_rid'=>'00000014','input_mode'=>'standard']]));
$admit('group',$groupChain,71,'00013483',['rechat_roster'=>['00013483'=>71,'FF00174A'=>72]]);
$groupSchema=$host->filter(Hooks::DIALOGUE_RESPONSE_SCHEMA, new \Chim\Managers\PluginManager\Api\Payload\ResponseSchemaPayload());
$groupContext=$host->filter(Hooks::DIALOGUE_CONTEXT_SECTIONS,new ContextSectionsPayload(PLAYTHROUGH,71,2,$groupChain,[],'Synthetic Adult'));
check(!isset($groupSchema->fields['awww_next']) && !$groupContext->pluginSections()
    && !in_array('Rendezvous',array_column($groupContext->sections['actions'] ?? [],'name'),true),
    'A native group root received private context, a private preference, or a practice proposal.');
$revisit = '88888888-8888-4888-8888-888888888888';
$host->filter(Hooks::DIALOGUE_REQUEST_RECEIVED, new DialogueRequestPayload($gameScope + [
    'chain_id'=>$revisit, 'routing'=>['target_mode'=>'direct','listener_rid'=>'00013483'],
    'dialogue'=>['speaker_rid'=>'00000014','input_mode'=>'standard'],
]));

$admit(OTHER_CHAIN,$revisit,71,'00013483');
$schema = $host->filter(Hooks::DIALOGUE_RESPONSE_SCHEMA, new \Chim\Managers\PluginManager\Api\Payload\ResponseSchemaPayload());
check(isset($schema->fields['awww_next']), 'Expected the player-only response field for this exact actor.');
$recall = new ContextSectionsPayload(PLAYTHROUGH, 71, 2, $revisit, [], 'Synthetic Adult');
check(str_contains(encode($host->filter(Hooks::DIALOGUE_CONTEXT_SECTIONS, $recall)->pluginSections()), 'broke free'),
    'The verified actor did not recall the escape after a PostgreSQL round trip.');
check(str_contains($service->overview($partyScope)['items'][0]['detail'], '0 active · 1 finished · 1 delivered'),
    'An outcome changed the totals or reactivated the encounter.');

check($observe('left',$cell)['ok']===1,'Departure was not accepted.');
$visit=$observe('return',$cell);
check(isset($visit['grant']) && $observe('return',$cell)['ok']===0, 'Return signal repeated on one visit.');
$reported=$observe('displayed',$cell+['grant'=>$visit['grant']]);
check($reported['ok']===1, 'The approved reminder was not recorded.');
$replyChoice = $host->filter(Hooks::DIALOGUE_REPLY_CHECKED, new \Chim\Managers\PluginManager\Api\Payload\ReplyCheckedPayload(
    OTHER_CHAIN,71,['awww_next'=>'check_exit'],['awww_next']));
check($replyChoice->field('awww_next')==='check_exit', 'The exact subject could not choose a practical follow-up.');
$promise = static fn (string $op, array $more=[]) => responseBody($host->handleRoute(PLUGIN,'POST','promises',
    encode($more+['op'=>$op,'ref'=>0x13483,'cell'=>0x5167,'source'=>'Synthetic.esp','door'=>0,'ticket'=>'','answer'=>-1]), [], $gameScope));
$agree = static function (string $op, array $more=[]) use ($promise) {
    $question = $promise($op,$more);
    check($question['status']==='ask', 'Expected informed '.$op.' confirmation, got '.encode($question));
    return $promise($op,$more+['ticket'=>$question['ticket'],'answer'=>1]);
};
check($agree('agreement')['status']==='saved', 'The two-sided reminder was not stored.');
check($promise('follow_up')['status']==='early', 'A reminder fired on its creation day.');
check($agree('task')['status']==='task_saved', 'The separate CHIM task failed.');
$rosterEvent(10000010,false,true);
check($promise('follow_up',['cell'=>0x999,'door'=>0x8891])['status']==='door_needed','Wrong destination accepted.');
$note=$agree('follow_up',['door'=>0x8891]);
check($note['status']==='door_note' && $note['task']==='completed', 'The confirmed door observation did not complete the matching task. '.encode($note));
check($promise('follow_up',['door'=>0x8891])['status']==='unavailable', 'Duplicate field note.');
// Exercise real offer, binding and consent through PluginHost without dispatching any game traffic.
// A held synthetic order must prevent the runner from ever queuing a script.
$drill = static fn(string $op,array $extra) => responseBody($host->handleRoute(PLUGIN,'POST','practice',
    encode($extra+['op'=>$op,'ref'=>0x13483,'cell'=>0x5167]), [], $gameScope));
$offerWalk = static function () use ($host,$gameScope,$revisit,$recall,$evidence,$drill,$game) {
    $host->filter(Hooks::DIALOGUE_REQUEST_RECEIVED, new DialogueRequestPayload($gameScope+[
        'chain_id'=>$revisit,'dialogue'=>['speaker_rid'=>'00000014','input_mode'=>'voice'],
        'routing'=>['target_mode'=>'direct','listener_rid'=>'00013483']]));
    $context = $host->filter(Hooks::DIALOGUE_CONTEXT_SECTIONS,$recall);
    check(in_array('Rendezvous',array_column($context->sections['actions'] ?? [],'name'),true),'Missing native action row for eligible companion.');
    $host->invokeOfferedAction(new \Chim\Managers\PluginManager\Api\Payload\DialogueReplyPayload(OTHER_CHAIN,
        ['message'=>'Shall we try the arch?','action'=>'Rendezvous','action_args'=>'choice=offer']));
    $proposal = $evidence->read()['practice']['offer'] ?? null;
    check(($proposal['id'] ?? null) === 71, 'The native action did not bind its source NPC.');
    $consent=$drill('accept',['ticket'=>$proposal['ticket']]);
    check(($consent['state'] ?? '')==='mark', 'The conversation could not advance to a landmark choice.');
    $command = responseBody($host->handleRoute(PLUGIN,'POST','control','{"op":"drill_mark"}',[],$gameScope));
    check($command === ['queued'=>1] && end($game->events) === ['name'=>'control','payload'=>['op'=>'drill_mark','key'=>$consent['key']]]
        && $evidence->read()['practice']['plan']['state'] === 'mark','Panel selection bypassed local point validation.');
    $trial=['key'=>$consent['key'],'spot'=>0x1200];
    $walk=$drill('mark',$trial);
    return [$consent,$trial,$walk];
};
[$consent,$trial,$walk]=$offerWalk();
check(($walk['state'] ?? '')==='confirm','The mark was misinterpreted as approval to walk.');
// Execute the stock plugin runner with its own wake file in this test's directory.
// WorkerWake uses __DIR__. Keep the native implementation and isolate its only filesystem write.
check(!class_exists(\Chim\Workers\Supervisor\WorkerWake::class, false),'WorkerWake already loaded.');
$fixture = realpath((string)getenv('AW_ESTRUS_FIXTURE'));
check($fixture !== false && dirname($fixture) === realpath($project.'/artifacts/host')
    && preg_match('/^run-[0-9]{8}T[0-9]{6}Z-[a-f0-9]{8}$/D',basename($fixture)), 'Bad offline fixture root.');
$wake = $server.'/workers/Supervisor/WorkerWake.php';
$local = $fixture.'/workers/Supervisor/WorkerWake.php';
check(mkdir(dirname($local),0700,true) && copy($wake,$local)
    && hash_file('sha256',$wake) === hash_file('sha256',$local),'Isolated worker wake implementation unavailable.');
require $local;
$ddl = file_get_contents($server.'/core/dbmanager/schema/tables.sql');
foreach (['core_npc_plan','core_npc_script_def'] as $name) {
    check(preg_match('/^CREATE TABLE '.$name.' \([\s\S]*?^\);/m',$ddl,$table)===1,'Missing native plan table.');
    $connection->executeStatement($table[0]);
}
$script=$registry->npcScripts()[PLUGIN]['scripts'][0] ?? null;
check(($script['name'] ?? '')==='Rendezvous','Missing installed automation.');
$connection->insert('core_npc_script_def',['def_id'=>TURN,'name'=>PLUGIN.'.'.$script['name'],'plugin_id'=>PLUGIN,
    'params'=>encode($script['params']),'program'=>encode($script['program'])]);
$connection->insert('core_npc_plan',['plan_id'=>CHAIN,'playthrough_id'=>PLAYTHROUGH,'character_id'=>71,'actors'=>'{}',
    'status'=>'active','kind'=>'plan','created_gamets'=>1,'steps'=>'[]','origin'=>'test']);
check(($drill('go',$trial+['walk'=>$walk['walk']])['state'] ?? '')==='busy', 'A competing order did not block practice.');
check($connection->fetchOne("SELECT count(*) FROM core_npc_plan WHERE character_id=71 AND status='active'")==1,
    'The competing order was modified.');
check(($drill('cancel',['key'=>$consent['key']])['state'] ?? '')==='clear','An unsuccessful walk could not be cancelled.');
// Complete the synthetic competing order. No worker, game or external service runs.
$connection->executeStatement("UPDATE core_npc_plan SET status='completed' WHERE plan_id=?", [CHAIN]);
[$consent,$trial,$walk]=$offerWalk();
$go=$trial+['walk'=>$walk['walk']];
$issued=$drill('go',$go);
check(($issued['state'] ?? '')==='walking','Native automation refused the free actor '.encode($issued));
$scriptId=$evidence->read()['practice']['plan']['script'] ?? '';
$running=$connection->fetchAssociative("SELECT origin, program FROM core_npc_plan WHERE kind='script' AND status='active' AND plan_id=?",[$scriptId]);
check(($running['origin'] ?? '')==='plugin:awww-estrus' && str_contains($running['program'],$walk['walk'])
    && str_contains($running['program'],'CanWalk') && str_contains($running['program'],'Synthetic.esp'),
    'Wrong script binding in the native runner.');
check($drill('go',$go)['accepted']===0 && $drill('poll',$go)['state']==='walking','The script ran twice or received an invented completion.');
$connection->executeStatement("UPDATE core_npc_plan SET status='completed' WHERE plan_id=?", [$scriptId]);
$host->deliver(PLUGIN, Hooks::NPC_PLAN_FINISHED, new \Chim\Managers\PluginManager\Api\Payload\NpcPlanFinishedEvent(
    PLAYTHROUGH,$scriptId,'script',null,'completed',null,$running['origin']));
check($drill('poll',$go)['state']==='inspect','The matching plan receipt did not open inspection.');
check($drill('sample',$go+['n'=>1,'near'=>1,'visible'=>1])['state']==='again','Sight required a second sample.');
usleep(800_000);
check($drill('sample',$go+['n'=>2,'near'=>1,'visible'=>0])['state']==='blind','Walk credited despite obstructed sight.');
check($drill('cancel',$trial)['state']==='clear','Cannot stop the tested rehearsal.');
// The old host context holds its original settings for the life of the request.
$pendingChain = '99999999-9999-4999-8999-999999999999';
$admit('pending',$pendingChain,71,'00013483');
$host->filter(Hooks::DIALOGUE_REQUEST_RECEIVED, new DialogueRequestPayload($gameScope + [
    'chain_id'=>$pendingChain, 'dialogue'=>['speaker_rid'=>'00000014','input_mode'=>'standard'], 'routing'=>['target_mode'=>'direct','listener_rid'=>'00013483'],
]));
$host->notifyFor(PLUGIN, Hooks::PLUGIN_SETTINGS_CHANGED,
    new \Chim\Managers\PluginManager\Api\Payload\SettingsChangedEvent(['aftermath'], ['aftermath'=>30], ['aftermath'=>0]));
$cancelled = new ContextSectionsPayload(PLAYTHROUGH, 71, 2, $pendingChain, [], 'Synthetic Adult');
check($host->filter(Hooks::DIALOGUE_CONTEXT_SECTIONS, $cancelled)->pluginSections() === [],
    'A private section survived a saved recall opt-out.');
check($readStatus()['heard'] === 1 && $finish($verdict, $gameScope) === 0,
    'Grant revocation either erased the neutral count or let an outcome reinstate recall.');

$ffPacket = ['run' => 2, 'step' => 1, 'ref' => -16771254, 'scene' => 'Estrus_Tentacle01_S41', 'count' => 1, 'mode' => 0];
$ffOffer = responseBody($host->handleRoute(PLUGIN, 'POST', 'pulse', encode($ffPacket), [], ['playthrough_id' => PLAYTHROUGH, 'session_id' => SESSION]));
check($ffOffer['accepted'] === 1 && $ffOffer['ticket'] !== '', 'Synthetic FF actor was not admitted to a new run.');
$ffWrongOwner = new TurnRequestedPayload(TURN_TWO, PLAYTHROUGH, 'plugin.awww-estrus.' . $ffOffer['kind'], 71, 'Synthetic Adult', 1, ['ticket' => $ffOffer['ticket']]);
check(!$host->filter(Hooks::PLUGIN_TURN_REQUESTED, $ffWrongOwner)->isReady(), 'Stable actor claimed an FF actor turn.');
$ffOwner = new TurnRequestedPayload(TURN_TWO, PLAYTHROUGH, 'plugin.awww-estrus.' . $ffOffer['kind'], 72, 'Synthetic Adult', 1, ['ticket' => $ffOffer['ticket']]);
check($host->filter(Hooks::PLUGIN_TURN_REQUESTED, $ffOwner)->isReady(), 'Exact FF actor did not own its offered turn.');

if (is_file($server . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'config.inc.php')) {
    $ffPromptStatus = 'skipped_config_present';
} else {
    check(!is_file($server . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'config.inc.php'), 'Unexpected isolated CHIM config.');
    $admit('ff',OTHER_CHAIN,72,'FF00174A');
    $ffRequest = new DialogueRequestPayload([
        'playthrough_id' => PLAYTHROUGH, 'session_id' => SESSION, 'chain_id' => OTHER_CHAIN,
        'dialogue'=>['speaker_rid'=>'00000014','input_mode'=>'voice'], 'routing' => ['target_mode'=>'direct','listener_rid' => 'FF00174A'],
    ]);
    $host->filter(Hooks::DIALOGUE_REQUEST_RECEIVED, $ffRequest);
    $unproved = new ContextSectionsPayload(PLAYTHROUGH, 72, 3, OTHER_CHAIN, [], 'Synthetic Adult');
    check($host->filter(Hooks::DIALOGUE_CONTEXT_SECTIONS, $unproved)->pluginSections() === [],
        'FF context was admitted without a fresh game proof.');
    $ffPromptStatus = 'passed';
}

// Only the relay is simulated. Retain the native request row, rate check, event namespace and proof route.
$ddl = file_get_contents($server . '/core/dbmanager/schema/tables.sql');
check(preg_match('/^CREATE TABLE core_plugin_request \([\s\S]*?^\);/m', $ddl, $table) === 1,
    'The pinned plugin request schema was not found.');
$connection->executeStatement($table[0]);
$requests = 0;
$transport = new \Chim\Managers\PluginManager\GameBridge(
    static function (string $method, array $wire) use (&$requests, $host, $gameScope, $ffPacket, $connection) {
        ++$requests;
        check(!$connection->isTransactionActive(), 'Held a write transaction across game dispatch.');
        check($method === 'plugin.mod_event' && $wire['plugin_id'] === PLUGIN
            && $wire['event'] === 'CHIM_Plugin_awww_estrus_proof'
            && $wire['playthrough_id'] === PLAYTHROUGH && $wire['session_id'] === SESSION,
            'Wrong event, owner or load on the real game bridge.');
        $args = json_decode($wire['str_arg'], true, flags: JSON_THROW_ON_ERROR);
        check($args['ref'] === $ffPacket['ref'] && $args['run'] === $ffPacket['run'] && strlen($args['nonce']) === 32,
            'Challenge lost the signed actor, run, or nonce.');
        $args += ['active'=>1,'scene'=>$ffPacket['scene'],'count'=>$ffPacket['count']];
        foreach ([[['ref'=>0x13483],0], [['run'=>1],0], [['active'=>0,'scene'=>'','count'=>-1],0],
                  [['count'=>2],0], [['scene'=>'Estrus_Tentacle01_S42'],0], [[],1], [[],0]] as [$patch, $expect]) {
            $received = responseBody($host->handleRoute(PLUGIN, 'POST', 'proof', encode($patch + $args), [], $gameScope));
            check($received['accepted'] === $expect, 'The nonce was accepted outside a single exact actor and run.');
        }
    });
$simulatedGame = new \Chim\Managers\PluginManager\HostGameService(PLUGIN, [], $transport);
$bridge = new \Awww\Estrus\Gateway($contexts[PLUGIN], new \Awww\Estrus\Storage($contexts[PLUGIN]),
    static fn (array $wire, int $deadline) => $simulatedGame->sendModEvent('proof', $wire));
$host->filter(Hooks::DIALOGUE_REQUEST_RECEIVED, new DialogueRequestPayload($gameScope + [
    'chain_id'=>TURN, 'dialogue'=>['speaker_rid'=>'00000014','input_mode'=>'voice'], 'routing'=>['target_mode'=>'direct','listener_rid'=>'FF00174A']
]));
check($requests === 0, 'Dispatched a game challenge during the blocking request hook.');
$admit('ff-proof',TURN,72,'FF00174A');
$direct = new ContextSectionsPayload(PLAYTHROUGH, 72, 3, TURN, [], 'Synthetic Adult');
check(count($bridge->sections($direct)->pluginSections()) === 1, 'The proven FF actor did not receive its own section.');
check($bridge->sections($direct)->pluginSections() === [] && $requests === 1, 'The same prompt was delivered twice.');
check((int)$connection->fetchOne("SELECT count(*) FROM core_plugin_request WHERE kind='mod_event' AND status='sent'") === 1,
    'Expected one native scoped mod-event request.');
check($service->overview(['playthroughId'=>PLAYTHROUGH,'sessionId'=>SESSION,'characterId'=>72])['items'] === [],
    'A private dynamic prompt proof was reused in the Department view.');

$connection->executeStatement('UPDATE core_playthrough SET companion_comment_session = ? WHERE playthrough_id = ?', [NEXT_SESSION, PLAYTHROUGH]);
$stalePulse = responseBody($host->handleRoute(PLUGIN, 'POST', 'pulse', encode(['run' => 2, 'step' => 2] + array_diff_key($ffPacket, ['step' => true])),
    [], ['playthrough_id' => PLAYTHROUGH, 'session_id' => SESSION]));
check($stalePulse['accepted'] === 0, 'A pulse from the previous active load was accepted.');
$staleOverview = $service->overview(['playthroughId' => PLAYTHROUGH, 'sessionId' => SESSION, 'characterId' => 71]);
check($staleOverview['items'] === [], 'The previous load ledger remained visible after session rotation.');
$replay = static fn(array $more)=>responseBody($host->handleRoute(PLUGIN,'POST','pulse',
    encode($more+$packet),[],['playthrough_id'=>PLAYTHROUGH,'session_id'=>NEXT_SESSION]));
$proposal=$replay([]);
check($proposal['kind']==='cry','Fresh load did not offer a count.');
$blocked=['step'=>2,'turn'=>'','ticket'=>$proposal['ticket'],'result'=>0,'reason'=>'busy'];
$wait=$replay($blocked);
check($wait['accepted']===1 && $wait['ticket']==='' && $wait['wait']===1 && $wait===$replay($blocked),
    'The native route dropped or replayed a locally blocked line.');
$retry=$replay(['step'=>3]);
check($retry['kind']==='cry' && $retry['ticket']!==$proposal['ticket'],'Pre-admission busy lost the original count.');
check($replay(['step'=>4,'mode'=>4])['accepted']===1,'Unable to close the previously busy encounter.');
check($failures->items === [], 'Pinned PluginHost counted adapter failures.');

$entityManager->close();
PluginHost::setShared(null);
echo encode([
    'status' => 'passed',
    'host' => 'pinned CHIM v4.0.0-beta.1',
    'database' => 'fresh private synthetic PostgreSQL',
    'checks' => [
        'native route and plugin registration', 'real stable and FF byRid actor resolution',
        'stable direct context, prompt scoping, and one-use turn ticket', 'same-name actor substitution refusal',
        'save-aware storage, Department scope, and deferred reply receipt',
        'FF actor ingest and owner-turn scope',
        'FF prompt proof gate ' . $ffPromptStatus,
        'game result counted exactly once after deferred text and JSONB round trip',
        'native scoped GameBridge challenge with simulated relay and single-use private FF context',
        'Department optional consumer with anonymous native party totals and selected character isolation',
        'verified OStim end, one-use outcome, private aftermath and stable playback total',
        'settings event revokes a pending direct context without erasing delivery counts',
        'native default and customized speech policy on the isolated host',
        'separate admission, deferred handoff and delivery',
        'interact party gap and real dismissal',
        'observed signal and one scoped return',
        'verified player preference and separate day-scale consent with native task and note',
        'native Rendezvous offer, consent and retained competing actor order',
        'private direct root versus a group root with the same listener',
        'free actor, native script creation, matched completion and blocked sight',
        'current-session invalidation after load rotation',
        'pre-turn busy refusal, repeated transport, next poll and closure',
    ],
    'live_game_or_provider_calls' => 0,
]) . PHP_EOL;
