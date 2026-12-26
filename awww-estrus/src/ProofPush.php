<?php
declare(strict_types=1);

namespace Awww\Estrus;

use Chim\Managers\GameRpc\{GameRpcClient, GameRpcException};
use Chim\Managers\PluginManager\{GameBridge, HostGameService};

/** Beta.1 timing adapter. Keep the native plugin ID, rate limit, load checks, request ID and game receipt. */
final class ProofPush
{
    public static function send(array $wire, int $deadline): bool
    {
        if ($deadline <= hrtime(true) || count($wire) !== 3
            || !is_int($wire['ref'] ?? null) || $wire['ref'] < -16777216 || $wire['ref'] >= -1
            || !is_int($wire['run'] ?? null) || $wire['run'] <= 0
            || !is_string($wire['nonce'] ?? null) || !preg_match('/\A[0-9a-f]{32}\z/', $wire['nonce'])) {
            return false;
        }
        try {
            // Resolve the same file as GameBridge, never accept a destination from the game, settings or request.
            $file = (new \ReflectionClass(GameBridge::class))->getFileName();
            if (!$file || !method_exists(GameRpcClient::class, 'callUntil')) {
                return false;
            }
            $config = dirname($file, 3) . '/config/config.inc.php';
            $url = is_readable($config) ? (require $config)['internal_api'] ?? null : null;
            $rpc = is_string($url) ? self::relay($url) : null;
            if (!$rpc) {
                return false;
            }
            // GameBridge's stock delivery timeout exceeds the entire synchronous hook budget.
            $cutoff = min($deadline, hrtime(true) + 100_000_000);
            $bridge = new GameBridge(static function (string $method, array $params) use ($rpc, $cutoff) {
                $ms = intdiv($cutoff - hrtime(true), 1_000_000);
                if ($ms < 1 || $method !== 'plugin.mod_event') {
                    throw new GameRpcException('Proof request expired.');
                }
                $rpc->callUntil($method, $params, $ms, $cutoff);
            });
            return (new HostGameService('awww-estrus', [], $bridge))->sendModEvent('proof', $wire)
                && hrtime(true) < $deadline;
        } catch (\Throwable) {
            // An unavailable beta relay never grants identity or stalls the dialogue with a fallback call.
            return false;
        }
    }

    public static function relay(string $url): ?GameRpcClient
    {
        $parts = parse_url($url);
        if (!$parts || !in_array($parts['scheme'] ?? '', ['http','https'], true)
            || isset($parts['user']) || isset($parts['query']) || isset($parts['fragment'])) {
            return null;
        }
        $host = $parts['host'] ?? '';
        if (!filter_var(trim($host, '[]'), FILTER_VALIDATE_IP)) {
            // A synchronous resolver can exceed the entire hook deadline before callUntil can poll.
            if (!filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)
                || !defined('CURL_VERSION_ASYNCHDNS') || !(curl_version()['features'] & CURL_VERSION_ASYNCHDNS)) {
                return null;
            }
        }
        return GameRpcClient::fromConfig(['internal_api'=>$url]);
    }
}
