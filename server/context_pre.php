<?php
declare(strict_types=1);

try {
    require_once __DIR__ . '/lib/sentence.php';
    require_once __DIR__ . '/lib/core_host.php';
    require_once __DIR__ . '/lib/estrus.php';

    chimRegisterPromptInjection('character_bottom', 'awww_bridge_memory', static function (string $slot, array $context): string {
        try {
            $request = $context['game_request'] ?? [];
            // The prompt display name can be a Narrator roleplay alias.
            $name = $GLOBALS['HERIKA_NAME'] ?? null;
            if (!is_array($request) || !is_string($name) || $name === '' || $name === 'The Narrator' ||
                $name !== ($context['herika_name'] ?? null)) {
                return '';
            }
            $memory = (new AwwwCoreHost($request))->promptContext($name);
            return $memory === null ? '' : awwwPromptLine($memory['memory'], $memory['player'], $memory['recentEnough']);
        } catch (Throwable) {
            return '';
        }
    });

    chimRegisterPromptInjection('character_bottom', 'awww_bridge_estrus', static function (string $slot, array $context): string {
        try {
            $name = $GLOBALS['HERIKA_NAME'] ?? null;
            if (!awwwEstrusName($name) || $name !== ($context['herika_name'] ?? null) || !awwwEstrusEnabled()) {
                return '';
            }
            $db = $GLOBALS['db'];
            $scope = awwwEstrusCurrentScope($db);
            if ($scope === null) {
                return '';
            }
            $npc = awwwEstrusNpc($db, $name);
            if (($npc['npc_name'] ?? null) !== $name || !is_string($npc['refid'] ?? null)) {
                return '';
            }
            return awwwEstrusPrompt(
                awwwEstrusDecodeState($npc['state']),
                $scope,
                time(),
                awwwEstrusDuration('active', AWWW_ESTRUS_ACTIVE_SECONDS),
                awwwEstrusDuration('aftermath', AWWW_ESTRUS_AFTERMATH_SECONDS),
                $npc['refid']
            );
        } catch (Throwable) {
            return '';
        }
    });
} catch (Throwable) {
    error_log('awww_bridge internal_error');
}
