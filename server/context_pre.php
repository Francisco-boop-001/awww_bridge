<?php
declare(strict_types=1);

try {
    require_once __DIR__ . '/lib/sentence.php';
    require_once __DIR__ . '/lib/core_host.php';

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
} catch (Throwable) {
    error_log('awww_bridge internal_error');
}
