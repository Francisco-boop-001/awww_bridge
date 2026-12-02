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
            $request = $context['game_request'] ?? [];
            $scope = awwwEstrusCurrentScope($db, $request[1] ?? null);
            if ($scope === null) {
                return '';
            }
            $npc = awwwEstrusNpc($db, $name);
            if (($npc['npc_name'] ?? null) !== $name || !is_string($npc['refid'] ?? null)) {
                return '';
            }
            $state = awwwEstrusDecodeState($npc['state']);
            $activeSeconds = awwwEstrusDuration('active', AWWW_ESTRUS_ACTIVE_SECONDS);
            $aftermathSeconds = awwwEstrusDuration('aftermath', AWWW_ESTRUS_AFTERMATH_SECONDS);
            $actorMark = null;
            $ref = awwwEstrusRef($npc['refid']);
            if (str_starts_with($ref ?? '', 'FF')) {
                if (!in_array($request[0] ?? null, ['inputtext', 'inputtext_s'], true) ||
                    ($_GET['profile'] ?? null) !== md5($name)) {
                    return '';
                }
                $snapshot = awwwEstrusPromptSnapshot($state, $scope, time(), $activeSeconds, $aftermathSeconds, $ref);
                $actorMark = $snapshot['encounter']['id'] ?? null;
                if (!is_string($actorMark) || !awwwEstrusRequestProof($name, $ref, $scope, $actorMark) ||
                    awwwEstrusCurrentScope($db, $request[1] ?? null) !== $scope) {
                    return '';
                }
                $current = awwwEstrusNpc($db, $name);
                if (($current['id'] ?? null) !== $npc['id'] || awwwEstrusRef($current['refid'] ?? null) !== $ref) {
                    return '';
                }
                // The encounter can advance or close while CHIM confirms the actor.
                $state = awwwEstrusDecodeState($current['state'] ?? null);
            }
            return awwwEstrusPrompt($state, $scope, time(), $activeSeconds, $aftermathSeconds, $npc['refid'], $actorMark);
        } catch (Throwable) {
            return '';
        }
    });
} catch (Throwable) {
    error_log('awww_bridge internal_error');
}
