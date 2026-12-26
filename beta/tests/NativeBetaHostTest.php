<?php
declare(strict_types=1);

use Chim\Managers\PluginManager\Api\Hooks;
use Chim\Managers\PluginManager\Api\Payload\GameEventPayload;
use Chim\Managers\PluginManager\Api\TurnKind;
use Chim\Managers\PluginManager\ManifestReader;
use Chim\Managers\PluginManager\PluginFailures;
use Chim\Managers\PluginManager\PluginHost;
use Chim\Managers\PluginManager\PluginRegistry;
use Chim\Testing\MemoryPluginContext;
use Chim\Testing\PluginTestCase;

final class NativeBetaHostTest extends PluginTestCase
{
    private const ID = 'awww-bridge';

    public function testNativeManifestAndCallerPrivacyBoundary(): void
    {
        $folder = $this->pluginFolder();
        $manifest = (new ManifestReader())->read($folder);
        self::assertSame(self::ID, $manifest->id);
        self::assertSame('0.2.0-beta.2', $manifest->version);
        self::assertContains(Hooks::GAME_EVENT_RECEIVED, $manifest->hooks);
        self::assertContains(Hooks::DIALOGUE_CONTEXT_SECTIONS, $manifest->hooks);
        self::assertSame([], $manifest->actions);
        self::assertSame('index.php', $manifest->page['url'] ?? null);
        self::assertSame('npc.php', $manifest->npcTab['url'] ?? null);
        self::assertNotEmpty($manifest->eventTypes);
        foreach ($manifest->eventTypes as $name => $event) {
            self::assertFalse($event['visible_to_npcs']);
            $eventType = 'plugin.' . self::ID . '.' . $name;
            $this->loadPlugin($folder);
            $attempt = new GameEventPayload(['type' => 'context.event', 'event_type' => $eventType]);
            $filtered = $this->filter(Hooks::GAME_EVENT_RECEIVED, $attempt);
            self::assertTrue($filtered->dropped);
        }
        $other = new GameEventPayload(['type' => 'context.event', 'event_type' => 'plugin.some-owner.scene']);
        self::assertSame($other, $this->filter(Hooks::GAME_EVENT_RECEIVED, $other));
        $turn = $this->contextSections(turnKind: TurnKind::NARRATOR);
        $filtered = $this->filter(Hooks::DIALOGUE_CONTEXT_SECTIONS, $turn);
        self::assertSame([], $filtered->pluginSections(), 'The narrator never receives the journal');
    }

    public function testNativeReceiptIsEligibleToStoreAndHiddenFromCorePromptSelection(): void
    {
        $this->loadPlugin($this->pluginFolder());
        $registry = new Chim\Managers\ContextManager\EventTypeRegistry([], $this->host()->eventTypes());
        $type = 'plugin.' . self::ID . '.scene_receipt';
        self::assertNotNull($registry->find($type));
        self::assertSame([], $registry->offeredPluginTypes());
        foreach (['00013483' => null, 'FF000A38' => str_repeat('a', 32)] as $ref => $marker) {
            $facts = [
                'text' => 'An Awww! journal scene was recorded.',
                'event_key' => str_repeat('b', 32),
                'form_id' => $ref,
                'label' => 'Synthetic actor',
                'end' => 'left',
                'seconds' => 9,
                'counts' => '8,0,0,0,0,0,0,0,0,0,0,0',
            ];
            if ($marker !== null) {
                $facts['marker'] = $marker;
            } else {
                $facts['actor_ref'] = 'skyrim.esm:00013483';
            }
            $event = Chim\Managers\ContextManager\ContextEventInput::fromGameRequest([
                'type' => 'context.event',
                'playthrough_id' => '43012864-2407-4630-9589-9823f9dde261',
                'event_type' => $type,
                'gamets' => 600,
                'gametm' => 2,
                'characters_present' => [['character_id' => 77, 'role' => 'subject']],
                'payload' => $facts,
            ], $registry);
            self::assertSame($ref, $event->payload['form_id']);
            self::assertSame($marker, $event->payload['marker'] ?? null);
            self::assertSame($facts['actor_ref'] ?? null, $event->payload['actor_ref'] ?? null);
        }
    }

    public function testGameRoutesRejectUnboundHttpRequestsInTheRealHost(): void
    {
        $this->loadPlugin($this->pluginFolder());
        foreach (['touch' => 'POST', 'proof' => 'POST', 'journal' => 'GET'] as $path => $method) {
            $response = $this->route($method, $path, '{}');
            self::assertNotNull($response, 'The real host registered ' . $path);
            self::assertContains($response->status, [401, 403, 409], 'The request needs the actual game route scope');
        }
        self::assertSame([], $this->context()->logs());
    }

    public function testInteropServiceLoadsOnlyForADeclaredCaller(): void
    {
        $folder = $this->pluginFolder();
        $fixture = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'awww-department-' . bin2hex(random_bytes(10));
        $caller = $fixture . DIRECTORY_SEPARATOR . 'department-fixture';
        self::assertTrue(mkdir($caller, 0700, true));
        $fakeManifest = $caller . DIRECTORY_SEPARATOR . 'plugin.json';
        try {
            file_put_contents($fakeManifest, json_encode([
                'id' => 'department-fixture',
                'name' => 'Department test caller',
                'version' => '1.0.0',
                'api' => '^1.0.0',
                'suggests' => [self::ID => '0.2.0-beta.2'],
            ], JSON_THROW_ON_ERROR));
            $reader = new ManifestReader();
            $registry = PluginRegistry::build([$reader->read($folder), $reader->read($caller)], [], dirname($folder));
            $failures = new class implements PluginFailures {
                public array $messages = [];

                public function record(string $id, string $error): bool
                {
                    $this->messages[] = "$id $error";
                    return false;
                }
            };
            $host = new PluginHost(
                $registry,
                dirname($folder),
                $failures,
                PHP_INT_MAX,
                null,
                static fn (string $id, array $entry): MemoryPluginContext =>
                    new MemoryPluginContext($id, $entry['version'], $entry['settings'], [], []),
            );
            $service = $host->service('department-fixture', self::ID, 'department');
            self::assertNotNull($service);
            self::assertTrue(is_callable([$service, 'overview']));
            $invalid = $service->overview(['playthroughId' => false, 'sessionId' => '', 'characterId' => '77']);
            self::assertSame(1, $invalid['version']);
            self::assertSame([], $invalid['items']);
            self::assertSame([], $failures->messages);
            $this->expectException(InvalidArgumentException::class);
            $host->service('undeclared-fixture', self::ID, 'department');
        } finally {
            @unlink($fakeManifest);
            @rmdir($caller);
            @rmdir($fixture);
        }
    }

    public function testTurnBindingConfirmsOneActorInTheOriginalGameLoad(): void
    {
        require_once $this->pluginFolder() . '/src/TurnBinding.php';
        $binding = new AwwwBridge\TurnBinding();
        $playthrough = '43012864-2407-4630-9589-9823f9dde261';
        $session = '59cb0e0b-5775-42fb-8252-30e7ae2cedb6';
        $active = ['playthrough_id' => $playthrough, 'session_id' => $session];
        $payload = $active + [
            'type' => 'dialogue.request',
            'chain_id' => 'original-turn-chain',
            'gamets' => 600,
            'dialogue' => ['speaker_rid' => '00000014', 'input_mode' => 'standard'],
            'routing' => ['target_mode' => 'direct', 'listener_rid' => 'ff000a38'],
        ];
        $wire = new Chim\Managers\PluginManager\Api\Payload\DialogueRequestPayload($payload);
        $player = new Chim\Managers\PluginManager\Api\Payload\ContextSectionsPayload(
            $playthrough, 77, 600, 'original-turn-chain', [], turnKind: TurnKind::PLAYER
        );
        $otherChain = new Chim\Managers\PluginManager\Api\Payload\ContextSectionsPayload(
            $playthrough, 77, 600, 'impostor-chain', [], turnKind: TurnKind::PLAYER
        );
        self::assertSame($wire, $binding->observe($wire), 'Observe without mutating dialogue or storing text');
        self::assertNull($binding->current($otherChain, $active), 'The same NPC and time on a different turn are insufficient');
        $binding->observe($wire);
        self::assertNull($binding->current($player, ['session_id' => 'same-playthrough-new-load'] + $active));
        $binding->observe($wire);
        self::assertSame('FF000A38', $binding->current($player, $active));
        self::assertNull($binding->current($player, $active), 'The prompt consumes its observation once');
        $typed = [
            'dialogue' => ['speaker' => ['reference_type' => 'actor', 'rid' => '00000014'], 'input_mode' => 'voice'],
            'routing' => ['target_mode' => 'direct', 'listener' => ['reference_type' => 'actor', 'rid' => 'FF000A38']],
        ] + $payload;
        $binding->observe(new Chim\Managers\PluginManager\Api\Payload\DialogueRequestPayload($typed));
        self::assertSame('FF000A38', $binding->current($player, $active), 'Native typed voice actor references are honored');
        foreach ([
            ['dialogue' => ['speaker_rid' => '00013483', 'input_mode' => 'standard']],
            ['dialogue' => ['speaker_rid' => '00000014', 'input_mode' => 'object']],
            ['routing' => ['target_mode' => 'auto', 'listener_rid' => 'FF000A38']],
            ['type' => 'dialogue.observation'],
            ['rechat_mode' => 'child'],
            ['routing' => ['target_mode' => 'direct', 'listener_rid' => '00000014']],
        ] as $variant) {
            $binding->observe(new Chim\Managers\PluginManager\Api\Payload\DialogueRequestPayload($variant + $payload));
            self::assertNull($binding->current($player, $active), 'Only ordinary, direct player input owns recall');
        }
    }

    public function testBoundedCallbackNeverUsesAnExpiredOrDifferentRpc(): void
    {
        require_once $this->pluginFolder() . '/src/BoundedProofPush.php';
        $make = new ReflectionMethod(AwwwBridge\BoundedProofPush::class, 'transport');
        $deadline = hrtime(true) + 250_000_000;
        $calls = [];
        $transport = $make->invoke(null, static function (...$args) use (&$calls): void {
            $calls[] = $args;
        }, $deadline);
        $transport('plugin.mod_event', ['challenge-test' => true]);
        self::assertCount(1, $calls);
        self::assertSame('plugin.mod_event', $calls[0][0]);
        self::assertGreaterThan(0, $calls[0][2]);
        self::assertLessThanOrEqual(250, $calls[0][2]);
        self::assertSame($deadline, $calls[0][3]);
        foreach ([[$transport, 'dialogue.request'], [$make->invoke(null, static function (): void {
            self::fail('An expired callback must not contact a transport.');
        }, hrtime(true) - 1), 'plugin.mod_event']] as [$send, $method]) {
            try {
                $send($method, []);
                self::fail('An expired or unrelated RPC must be refused.');
            } catch (Chim\Managers\GameRpc\GameRpcException) {
                self::assertCount(1, $calls);
            }
        }
    }

    private function pluginFolder(): string
    {
        $staged = getenv('AWWW_CHIM4_FIXTURE_PLUGIN');
        return is_string($staged) && $staged !== '' ? $staged : dirname(__DIR__) . '/CHIM/Plugins/' . self::ID;
    }
}
