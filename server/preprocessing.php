<?php
declare(strict_types=1);

global $gameRequest;
$type = $gameRequest[0] ?? null;
// ShARMAT may rename a native callback before Awww! runs. CHIM snapshots
// its original type before dispatch. Leave every other cooldown untouched.
if ($type === 'nsfw_blocked_cooldown') {
    $original = strtolower((string) ($GLOBALS['AUDIT_RUNID_REQUEST'] ?? ''));
    if (in_array($original, ['ext_nsfw_npc_orgasm', 'ext_nsfw_orgasm'], true)) {
        $type = $original;
    }
}
if (in_array($type, ['ext_nsfw_npc_orgasm', 'ext_nsfw_orgasm', 'ext_awww_estrus_cry'], true)) {
    require_once __DIR__ . '/lib/estrus_cry.php';
    if ($type === AWWW_ESTRUS_CRY_EVENT) {
        terminate();
        exit;
    }
    $event = awwwEstrusCryParse([0 => $type] + $gameRequest);
    if ($event === null || !awwwEstrusEnabled()) {
        return;
    }
    awwwEstrusSignalCry();
    try {
        // Confirm the count while it is fresh, before CHIM waits for MAIN.
        $prepared = awwwEstrusPrepareCry($GLOBALS['db'], $gameRequest, $event, $_GET['profile'] ?? null);
        if ($prepared !== null && chimInteractionAllowed() && awwwEstrusWaitForMain()) {
            // We hold the normal MAIN lock. Core still owns its regular release.
            $GLOBALS['external_fast_commands'][] = AWWW_ESTRUS_CRY_EVENT;
            $GLOBALS['awww_estrus_cry_event'] = $prepared;
            $gameRequest[0] = AWWW_ESTRUS_CRY_EVENT;
            $gameRequest[3] = '';
            return;
        }
    } catch (Throwable) {
        error_log('awww_bridge estrus_cry_intake_error');
    }
    terminate();
    exit;
}
if ($type === 'ext_awww_estrus_reaction') {
    // Only a successfully checked, actor-targeted suggestion can enter this route.
    terminate();
    exit;
}
if (is_string($type) && strcasecmp($type, 'ext_passive_awww_estrus') === 0) {
    try {
        require_once __DIR__ . '/lib/estrus.php';
        if (awwwEstrusEnabled()) {
            $db = $GLOBALS['db'];
            $body = $gameRequest[3] ?? null;
            if (is_string($body) && !str_starts_with(ltrim($body), '{') && stripos($body, 'awww_suggestion@') !== false) {
                require_once __DIR__ . '/lib/estrus_reaction.php';
                $offer = awwwEstrusReactionParse($body);
                $prepared = $offer === null ? null : awwwEstrusPrepareReaction($db, $gameRequest, $offer);
                if ($prepared !== null) {
                    $GLOBALS['external_fast_commands'][] = AWWW_ESTRUS_REACTION_EVENT;
                    $GLOBALS['awww_estrus_offer'] = $prepared;
                    $gameRequest[0] = AWWW_ESTRUS_REACTION_EVENT;
                    $gameRequest[3] = '';
                    return;
                }
            }
            $event = awwwEstrusParse($gameRequest);
            if ($event !== null && ($scope = awwwEstrusCurrentScope($db, $gameRequest[1] ?? null)) !== null) {
                awwwEstrusHandle($db, $scope, $event, time(), logEvent(...));
            }
        }
    } catch (Throwable) {
        error_log('awww_bridge estrus_intake_error');
    }
    if (function_exists('terminate')) {
        terminate();
    }
    exit;
}
if (!is_string($type) || strtolower(trim($type)) !== 'awww_scene') {
    return;
}

try {
    require_once __DIR__ . '/lib/intake.php';
    require_once __DIR__ . '/lib/core_host.php';
    require_once __DIR__ . '/lib/estrus.php';
    $actorEvent = awwwActorPacket($gameRequest);
    if ($actorEvent !== null) {
        $db = $GLOBALS['db'];
        $actorScope = awwwEstrusCurrentScope($db, $gameRequest[1] ?? null);
        if ($actorScope !== null) {
            awwwActorHandle($db, $actorScope, $actorEvent, time());
        }
        terminate();
        exit;
    }
    $host = new AwwwCoreHost($gameRequest);
    $outcome = awwwHandle($gameRequest, $host);
    if ($outcome !== null) {
        $host->applyOutcome($outcome);
        return;
    }
} catch (Throwable) {
    error_log('awww_bridge internal_error');
}
if (function_exists('terminate')) {
    terminate();
}
exit;
