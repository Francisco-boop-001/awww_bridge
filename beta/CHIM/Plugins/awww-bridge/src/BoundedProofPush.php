<?php
declare(strict_types=1);

namespace AwwwBridge;

use Chim\Managers\GameRpc\GameRpcClient;
use Chim\Managers\GameRpc\GameRpcException;
use Chim\Managers\PluginManager\GameBridge;
use Chim\Managers\PluginManager\HostGameService;
use Closure;
use ReflectionClass;
use Throwable;

/** Keeps beta.1's default two-second game transport outside the synchronous prompt path. */
final class BoundedProofPush
{
    private const DELIVERY_NS = 100_000_000;

    public static function send(array $wire, int $deadlineNs): bool
    {
        if ($deadlineNs <= hrtime(true)
            || !is_string($wire['challenge'] ?? null)
            || preg_match('/\A[0-9a-f]{32}\z/', $wire['challenge']) !== 1
            || !is_int($wire['form_id'] ?? null) || $wire['form_id'] < -16777216 || $wire['form_id'] >= 0) {
            return false;
        }

        try {
            $client = self::configuredRelay();
            if ($client === null) {
                return false;
            }
            $sendBy = min($deadlineNs, hrtime(true) + self::DELIVERY_NS);
            $bridge = new GameBridge(self::transport($client->callUntil(...), $sendBy));
            $game = new HostGameService('awww-bridge', [], $bridge);
            $queued = $game->sendModEvent('prove_actor', [
                'challenge' => $wire['challenge'],
                'form_id' => $wire['form_id'],
            ]);

            return $queued && hrtime(true) < $deadlineNs;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Use the same internal relay as CHIM's own GameBridge. Requiring a numeric address avoids
     * a blocking DNS lookup on the prompt path. The bridge still creates and scopes the push.
     */
    private static function configuredRelay(): ?GameRpcClient
    {
        if (!method_exists(GameRpcClient::class, 'callUntil')) {
            return null;
        }
        $bridge = (new ReflectionClass(GameBridge::class))->getFileName();
        $path = is_string($bridge) ? dirname($bridge, 3) . '/config/config.inc.php' : '';
        if ($path === '' || !is_readable($path)) {
            return null;
        }
        $settings = require $path;
        $url = is_array($settings) ? ($settings['internal_api'] ?? null) : null;
        if (!is_string($url) || $url === '') {
            return null;
        }
        $parts = parse_url($url);
        $host = is_array($parts) ? trim((string) ($parts['host'] ?? ''), '[]') : '';
        if (filter_var($host, FILTER_VALIDATE_IP) === false) {
            return null;
        }

        return GameRpcClient::fromConfig(['internal_api' => $url]);
    }

    private static function transport(Closure $callUntil, int $sendBy): Closure
    {
        return static function (string $method, array $params) use ($callUntil, $sendBy): void {
            $remaining = intdiv($sendBy - hrtime(true), 1_000_000);
            if ($method !== 'plugin.mod_event' || $remaining < 1) {
                throw new GameRpcException('Actor proof dispatch expired.');
            }
            $callUntil($method, $params, $remaining, $sendBy);
        };
    }
}
