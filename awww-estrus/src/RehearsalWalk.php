<?php
declare(strict_types=1);

namespace Awww\Estrus;

use Chim\Managers\PluginManager\Api\PluginContext;

/** The native runner resolves both form arguments as loaded references. Never resolve a character by name. */
class RehearsalWalk
{
    public function __construct(private readonly PluginContext $host) {}

    public function start(int $ref, int $spot, string $token): string
    {
        return $this->host->core()->automations()->run('Rendezvous', $this->arguments($ref,$spot,$token))['script_id'];
    }

    public function arguments(int $ref, int $spot, string $token): array
    {
        // PluginRpc::actorOf accepts an empty plugin only for FF. The landmark uses ScriptRpc::formOf,
        // which also accepts a loaded integer. Bind the walker's exact owner, including the light index.
        $rid = sprintf('%08X', $ref & 0xffffffff);
        $light = str_starts_with($rid,'FE');
        $prefix = substr($rid,0,$light ? 5 : 2);
        $matches = $this->host->database()->fetchAll(
            'SELECT reported_name FROM core_game_files WHERE formid_prefix = ? AND is_light = ?::boolean LIMIT 2',
            [$prefix,$light ? 'true' : 'false']);
        if ($prefix === 'FF' || count($matches) !== 1) {
            throw new \InvalidArgumentException('No unique owner for placed rehearsal actor.');
        }
        $local = substr($rid,strlen($prefix));
        return ['walker'=>$matches[0]['reported_name'] . ':0x' . $local, 'spot'=>$spot, 'ticket'=>$token];
    }

    public function stop(string $id): void
    {
        $this->host->core()->automations()->stop($id);
    }
}
