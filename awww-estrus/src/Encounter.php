<?php
declare(strict_types=1);

namespace Awww\Estrus;

require_once __DIR__ . '/Scene.php';
require_once __DIR__ . '/Voice.php';

final class Encounter
{
    private const VERSION = 1;
    private const ACTIVE_FRESH_SECONDS = 45;
    private const CRY_TTL_SECONDS = 15;
    private const STAGE_TTL_SECONDS = 20;
    private const HOLD_SECONDS = 30;
    private const RECEIPT_TIMEOUT = 90; // Same as the game listener. Never retry a missing receipt.
    private const MAX_QUEUE = 16;
    private const MAX_COUNT_BURST = 8;
    private const MAX_RECEIPTS = 24;
    private const BUSY_REASONS = ['busy', 'director_scene', 'push_to_talk', 'comment_owned'];

    public static function pulse(array &$state, array $packet, int $now, array $settings, ?callable $readGap = null): array
    {
        $fallbackStep = is_int($packet['step'] ?? null) && $packet['step'] > 0
            ? $packet['step']
            : (is_int($state['step'] ?? null) ? $state['step'] : 0);
        $reject = self::response(null, 0, $fallbackStep, $now);

        if ($now < 0 || !self::validSettings($settings) || !self::validState($state)) {
            return $reject;
        }
        $wire = self::normalizeWire($packet);
        if ($wire === null) {
            return $reject;
        }
        $plan = self::plan($state, $wire);
        if ($plan === null) {
            return $reject;
        }

        $next = $state;
        if (isset($wire['ticket'])) {
            self::applyReceipt($next, $wire, $now);
        }

        if ($plan === 'new' || $plan === 'new_run') {
            $next = self::start($wire, Scene::parse($wire['scene']), $now, $settings);
        } elseif ($plan === 'advance') {
            self::advance($next, $wire, Scene::parse($wire['scene']), $now, $settings);
        }

        self::applySettings($next, $settings, $now);
        self::issueNext($next, $now, $readGap);
        if (!self::validState($next)) {
            return $reject;
        }

        $state = $next;
        return self::response($state, 1, $wire['step'], $now);
    }

    public static function claim(
        array &$state,
        string $ticket,
        string $kind,
        string $turnId,
        int $now,
        array $settings
    ): ?array {
        if ($now < 0 || !self::validSettings($settings) || !self::validState($state) ||
            $state === [] || !self::validTurnId($turnId) || !is_string($ticket) ||
            preg_match('/\A[a-f0-9]{32}\z/i', $ticket) !== 1) {
            return null;
        }

        $ticket = strtolower($ticket);
        $kind = strtolower($kind);
        $pending = $state['pending'] ?? null;
        if (is_array($pending)) {
            $enabled = $pending['kind'] === 'cry'
                ? $settings['cries']
                : ($settings['reactions'] && $settings['chance'] > 0);
            if (!$enabled && ($pending['claim_state'] ?? null) === 'offered') {
                $state['last'] = 'skipped';
                $state['lastKind'] = $pending['kind'];
                $state['pending'] = null;
                return null;
            }
        }
        if (!is_array($pending) || ($pending['ticket'] ?? null) !== $ticket ||
            ($pending['kind'] ?? null) !== $kind || !in_array($kind, ['cry', 'stage'], true) ||
            ($pending['claim_state'] ?? null) !== 'offered' || ($state['mode'] ?? null) !== 0 ||
            !self::ticketFresh($pending, $now) || !self::snapshotFresh($state, $now) ||
            !self::opportunityCurrent($pending, $state)) {
            return null;
        }

        $state['pending']['claim_state'] = 'claimed';
        $state['pending']['turn_id'] = strtolower($turnId);
        $state['pending']['claimed_at'] = $now;
        $state['pending']['phase_at'] = $state['phase_at'];
        $description = Voice::instruction($kind, !empty($pending['hold']), $state['last_style'] ?? null);
        $purpose = Voice::purpose($state,$pending);
        $state['pending']['purpose'] = $purpose;
        $description['instruction'] .= Voice::direction($purpose,$pending['set']);
        $situation = Voice::situation(
            $state,
            true,
            $kind === 'cry' ? (int) $pending['count'] : null,
            !empty($pending['hold'])
        );

        return [
            'instruction' => $description['instruction'],
            'situation' => $situation,
            'max_words' => $description['max_words'],
        ];
    }

    public static function generated(array &$state, string $turnId, string $text, int $now): void
    {
        if ($now < 0 || !self::validState($state) || $state === [] || !self::validTurnId($turnId)) {
            return;
        }
        $turnId = strtolower($turnId);
        $fingerprint = Voice::styleFingerprint($text);
        if ($fingerprint === null) {
            return;
        }

        $pending = $state['pending'] ?? null;
        if (is_array($pending) && ($pending['claim_state'] ?? null) === 'claimed' &&
            ($pending['turn_id'] ?? null) === $turnId) {
            $state['pending']['generated_style'] = $fingerprint;
            return;
        }

        foreach ($state['receipts'] as $receipt) {
            if (($receipt['turn'] ?? null) === $turnId && ($receipt['result'] ?? null) === 1) {
                $order = is_int($receipt['heard_order'] ?? null) ? $receipt['heard_order'] : 0;
                if ($order >= ($state['last_style_order'] ?? 0)) {
                    $state['last_style'] = $fingerprint;
                    $state['last_style_order'] = $order;
                }
                return;
            }
        }
    }

    /** Preserve the terminal packet and its receipt sequence. A verdict only annotates a verified thread end. */
    public static function outcome(array &$state, int $mode, int $now, int $minutes = 60): bool
    {
        if (($state['mode'] ?? null) !== 4 || !in_array($mode, [1,2], true)
            || !self::validState($state) || !self::mayRecall($state, $now, $minutes)) {
            return false;
        }
        if (isset($state['outcome'])) {
            return $state['outcome'] === $mode;
        }
        $state['outcome'] = $mode;
        return true;
    }

    /** Shortening recall never modifies the retention period for delivery statistics. */
    public static function restrictRecall(array &$state, int $minutes): void
    {
        if (($state['mode'] ?? 0) !== 0 && is_int($state['ended_at'] ?? null)) {
            $state['recall_until'] = min($state['recall_until'] ?? $state['aftermath_until'],
                $state['ended_at'] + max(0, $minutes) * 60);
        }
    }

    private static function mayRecall(array $state, int $now, int $minutes): bool
    {
        if (!self::contextFresh($state, $now)) {
            return false;
        }
        if ($state['mode'] === 0) {
            return true;
        }
        self::restrictRecall($state, $minutes);
        return $state['recall_until'] > $state['ended_at'] && $now <= $state['recall_until'];
    }

    public static function context(array $state, int $now, int $minutes = 60): ?string
    {
        if ($now < 0 || !self::validState($state) || $state === [] || !self::mayRecall($state, $now, $minutes)) {
            return null;
        }
        $state['mode'] = $state['outcome'] ?? $state['mode'];
        return Voice::situation($state, $state['mode'] === 0);
    }

    public static function status(array $state, int $now): ?array
    {
        if ($now < 0 || !self::validState($state) || $state === [] || !self::contextFresh($state, $now)) {
            return null;
        }

        $pendingCount = 0;
        $last = is_string($state['last'] ?? null) ? $state['last'] : 'none';
        $lastKind = is_string($state['lastKind'] ?? null) ? $state['lastKind'] : '';
        $pending = $state['pending'] ?? null;
        if (is_array($pending)) {
            $waiting = $pending['claim_state'] === 'claimed'
                ? !self::claimTimedOut($pending, $now)
                : self::ticketFresh($pending, $now) && self::opportunityCurrent($pending, $state);
            if ($waiting) {
                ++$pendingCount;
            } else {
                $last = 'expired';
                $lastKind = $pending['kind'];
            }
        }
        foreach ($state['queue'] as $item) {
            if (self::ticketFresh($item, $now) && self::opportunityCurrent($item, $state)) {
                ++$pendingCount;
            }
        }

        return [
            'active' => ($state['mode'] ?? null) === 0,
            'heard' => $state['heard'],
            'pending' => $pendingCount,
            'last' => $last,
            'lastKind' => $lastKind,
        ];
    }

    public static function delivery(array $state, int $now): string
    {
        $pending = $state['pending'] ?? null;
        if (!$pending) {
            return $state['last'] === 'played' ? 'delivered' : $state['last'];
        }
        if ($pending['claim_state'] === 'claimed') {
            return self::claimTimedOut($pending, $now) ? 'unknown' : (!empty($pending['sent']) ? 'handoff' : 'accepted');
        }
        return self::ticketFresh($pending, $now) ? 'offered' : 'expired';
    }

    private static function validSettings(array $settings): bool
    {
        $required = ['cries', 'reactions', 'chance', 'cooldown', 'aftermath'];
        if (count($settings) !== count($required) || array_diff(array_keys($settings), $required) !== []) {
            return false;
        }
        return is_bool($settings['cries'] ?? null) &&
            is_bool($settings['reactions'] ?? null) &&
            is_int($settings['chance'] ?? null) && $settings['chance'] >= 0 && $settings['chance'] <= 100 &&
            is_int($settings['cooldown'] ?? null) && $settings['cooldown'] >= 5 && $settings['cooldown'] <= 120 &&
            is_int($settings['aftermath'] ?? null) && $settings['aftermath'] >= 0 && $settings['aftermath'] <= 60;
    }

    private static function normalizeWire(array $packet): ?array
    {
        $required = ['run', 'step', 'ref', 'scene', 'count', 'mode'];
        $receiptKeys = ['ticket', 'turn', 'result', 'reason'];
        $allowed = [...$required, ...$receiptKeys];
        if (array_diff(array_keys($packet), $allowed) !== []) {
            return null;
        }
        foreach ($required as $key) {
            if (!array_key_exists($key, $packet)) {
                return null;
            }
        }

        foreach (['run', 'step', 'ref', 'count', 'mode'] as $key) {
            if (!is_int($packet[$key])) {
                return null;
            }
        }
        if ($packet['run'] < 1 || $packet['run'] > 2147483647 ||
            $packet['step'] < 1 || $packet['step'] > 2147483647 ||
            $packet['ref'] === 0 || $packet['ref'] < -2147483648 || $packet['ref'] > 2147483647 ||
            $packet['count'] < 0 || $packet['count'] > 2147483647 ||
            !in_array($packet['mode'], [0, 1, 2, 3, 4], true) ||
            !is_string($packet['scene']) || Scene::parse($packet['scene']) === null) {
            return null;
        }

        $wire = [
            'run' => $packet['run'],
            'step' => $packet['step'],
            'ref' => $packet['ref'],
            'scene' => strtolower($packet['scene']),
            'count' => $packet['count'],
            'mode' => $packet['mode'],
        ];

        $presentReceipt = array_values(array_filter($receiptKeys, static fn(string $key): bool => array_key_exists($key, $packet)));
        if ($presentReceipt === []) {
            return $wire;
        }
        if (count($presentReceipt) !== count($receiptKeys)) {
            return null;
        }

        $ticket = $packet['ticket'];
        $turn = $packet['turn'];
        $result = $packet['result'];
        $reason = $packet['reason'];
        if (!is_string($ticket) || preg_match('/\A[a-f0-9]{32}\z/i', $ticket) !== 1 ||
            !is_string($turn) || ($turn !== '' && !self::validTurnId($turn)) ||
            !is_int($result) || !in_array($result, [-1, 0, 1], true) ||
            !is_string($reason) || ($reason !== '' && preg_match('/\A[a-z][a-z0-9_]{0,47}\z/i', $reason) !== 1)) {
            return null;
        }

        $ticket = strtolower($ticket);
        $turn = strtolower($turn);
        $reason = strtolower($reason);
        if (($result === 1 && ($turn === '' || $reason !== '')) ||
            ($result === -1 && ($turn === '' || $reason === '')) ||
            ($result === 0 && (($turn === '' && !in_array($reason, ['stale', 'not_queued', 'busy'], true)) || $reason === ''))) {
            return null;
        }

        $wire['ticket'] = $ticket;
        $wire['turn'] = $turn;
        $wire['result'] = $result;
        $wire['reason'] = $reason;
        return $wire;
    }

    private static function plan(array $state, array $wire): ?string
    {
        if ($state === []) {
            return $wire['step'] === 1 && $wire['mode'] === 0 ? 'new' : null;
        }

        if ($wire['ref'] !== $state['ref']) {
            return null;
        }
        if ($wire['run'] < $state['run']) {
            return null;
        }
        if ($wire['run'] > $state['run']) {
            return $wire['step'] === 1 && $wire['mode'] === 0 ? 'new_run' : null;
        }
        if ($wire['step'] < $state['step']) {
            return null;
        }
        if ($wire['step'] === $state['step']) {
            return self::sameWire($wire, $state['last_wire']) ? 'duplicate' : null;
        }
        if ($state['mode'] === 4 && ($wire['scene'] !== $state['scene'] || $wire['count'] !== $state['count'])) {
            return null;
        }
        if ($wire['count'] < $state['count'] ||
            Scene::parse($wire['scene'])['set'] !== $state['set'] ||
            ($state['mode'] !== 0 && $wire['mode'] !== $state['mode'])) {
            return null;
        }
        return 'advance';
    }

    private static function sameWire(array $left, array $right): bool
    {
        if (count($left) !== count($right)) {
            return false;
        }
        foreach ($left as $key => $value) {
            if (!array_key_exists($key, $right) || $right[$key] !== $value) {
                return false;
            }
        }
        return true;
    }

    private static function start(array $wire, array $scene, int $now, array $settings): array
    {
        $state = [
            'v' => self::VERSION,
            'run' => $wire['run'],
            'step' => $wire['step'],
            'ref' => $wire['ref'],
            'scene' => $wire['scene'],
            'set' => $scene['set'],
            'stage' => $scene['stage'],
            'phase' => $scene['phase'],
            'count' => $wire['count'],
            'mode' => $wire['mode'],
            'at' => $now,
            'phase_at' => $now,
            'ended_at' => 0,
            'aftermath_until' => 0,
            'heard' => 0,
            'pending' => null,
            'queue' => [],
            'receipts' => [],
            'last' => 'none',
            'lastKind' => '',
            'last_style' => null,
            'last_style_order' => 0,
            'last_reaction_at' => null,
            'last_hold_at' => null,
            'last_wire' => $wire,
        ];

        if ($wire['mode'] === 0) {
            $count = $wire['count'] > 0 && $settings['cries']
                ? self::countOpportunity($state, $scene, $wire['count'], $now, $wire['step'])
                : null;
            $stage = self::stageOpportunity($state, $scene, $now, $settings, false);
            if ($count !== null) {
                $state['queue'][] = $count;
            }
            if ($stage !== null) {
                $state['queue'][] = $stage;
            }
        }
        return $state;
    }

    private static function advance(array &$state, array $wire, array $scene, int $now, array $settings): void
    {
        $oldMode = $state['mode'];
        $oldCount = $state['count'];
        $oldScene = Scene::parse($state['scene']);
        $oldPhase = $oldScene['phase'];
        $phaseChanged = $scene['phase'] !== $oldPhase;
        $newMode = $wire['mode'];

        $state['run'] = $wire['run'];
        $state['step'] = $wire['step'];
        $state['ref'] = $wire['ref'];
        $state['scene'] = $wire['scene'];
        $state['set'] = $scene['set'];
        $state['stage'] = $scene['stage'];
        $state['phase'] = $scene['phase'];
        $state['count'] = $wire['count'];
        $state['mode'] = $newMode;
        $state['at'] = $now;
        $state['last_wire'] = $wire;

        if (isset($state['pending']) && self::claimTimedOut($state['pending'], $now)) {
            $state['last'] = 'expired';
            $state['lastKind'] = $state['pending']['kind'];
            $state['pending'] = null;
        }

        if ($newMode !== 0) {
            if ($oldMode === 0) {
                $state['ended_at'] = $now;
                $state['aftermath_until'] = $newMode === 3 ? $now : $now + ($settings['aftermath'] * 60);
            }
            $state['queue'] = [];
            if (is_array($state['pending'] ?? null)) {
                if (($state['pending']['claim_state'] ?? null) === 'offered') {
                    $state['last'] = 'expired';
                    $state['lastKind'] = $state['pending']['kind'];
                    $state['pending'] = null;
                } else {
                    $state['pending']['stale'] = true;
                }
            }
            return;
        }

        $countRose = $wire['count'] > $oldCount;
        $preemptedStage = null;
        $pending = $state['pending'] ?? null;
        if ($countRose && $settings['cries'] && is_array($pending) &&
            ($pending['kind'] ?? null) === 'stage' && ($pending['claim_state'] ?? null) === 'offered') {
            if (($pending['phase'] ?? null) === $scene['phase'] && self::ticketFresh($pending, $now)) {
                $preemptedStage = self::asOpportunity($pending);
                $preemptedStage['scene'] = $wire['scene'];
                $preemptedStage['stage'] = $scene['stage'];
                $preemptedStage['step'] = $wire['step'];
                $preemptedStage['count'] = $wire['count'];
            } else {
                $state['last'] = 'expired';
                $state['lastKind'] = 'stage';
            }
            $state['pending'] = null;
        }

        if ($phaseChanged) {
            $state['phase_at'] = $now;
            $state['last_hold_at'] = null;
        }

        self::pruneOpportunities($state, $now);
        $countEvents = [];
        if ($countRose && $settings['cries']) {
            $first = max($oldCount + 1, $wire['count'] - self::MAX_COUNT_BURST + 1);
            for ($count = $first; $count <= $wire['count']; ++$count) {
                $countEvents[] = self::countOpportunity($state, $scene, $count, $now, $wire['step']);
            }
        }

        $stageEvent = null;
        if ($preemptedStage === null) {
            if ($phaseChanged) {
                $stageEvent = self::stageOpportunity($state, $scene, $now, $settings, false);
            } else {
                $stageEvent = self::stageOpportunity($state, $scene, $now, $settings, true);
            }
        }

        foreach ($countEvents as $event) {
            self::enqueue($state, $event);
        }
        if ($preemptedStage !== null || $stageEvent !== null) {
            self::enqueue($state, $preemptedStage ?? $stageEvent);
        }

        if (is_array($state['pending'] ?? null) &&
            ($state['pending']['claim_state'] ?? null) === 'offered' &&
            ($state['pending']['kind'] ?? null) === 'stage' &&
            ($state['pending']['phase'] ?? null) === $scene['phase']) {
            $state['pending']['scene'] = $wire['scene'];
            $state['pending']['stage'] = $scene['stage'];
            $state['pending']['step'] = $wire['step'];
            $state['pending']['count'] = $wire['count'];
        }
    }

    private static function countOpportunity(array $state, array $scene, int $count, int $now, int $step): array
    {
        return [
            'kind' => 'cry',
            'run' => $state['run'],
            'step' => $step,
            'scene' => $scene['scene'],
            'set' => $scene['set'],
            'stage' => $scene['stage'],
            'phase' => $scene['phase'],
            'count' => $count,
            'created_at' => $now,
            'expires_at' => $now + self::CRY_TTL_SECONDS,
            'hold' => false,
        ];
    }

    private static function stageOpportunity(
        array &$state,
        array $scene,
        int $now,
        array $settings,
        bool $hold
    ): ?array {
        if (!$settings['reactions'] || !Scene::isActive($scene['stage']) ||
            ($hold && !in_array($scene['phase'], ['s4', 's6'], true)) ||
            (!$hold && Scene::isClimax($scene['set'], $scene['stage'])) ||
            (str_starts_with($scene['phase'], 's9'))) {
            return null;
        }

        if ($hold) {
            // A long-running turn can outlive the next assessment interval.
            $pending = $state['pending'] ?? [];
            if (($pending['purpose'] ?? '') === 'assess' && $pending['phase'] === $scene['phase']
                && $pending['phase_at'] === $state['phase_at']) {
                return null;
            }
            $last = $state['delivered_stage'] ?? [];
            if (($last['purpose'] ?? '') === 'assess' && $last['phase'] === $scene['phase']
                && $last['phase_at'] === $state['phase_at']) {
                return null;
            }
            if ($now - $state['phase_at'] < self::HOLD_SECONDS ||
                (is_int($state['last_hold_at']) && $now - $state['last_hold_at'] < self::HOLD_SECONDS)) {
                return null;
            }
        }

        $lastReaction = $state['last_reaction_at'];
        if (is_int($lastReaction) && $now - $lastReaction < $settings['cooldown']) {
            return null;
        }
        if ($settings['chance'] === 0) {
            return null;
        }

        $state['last_reaction_at'] = $now;
        if ($hold) {
            $state['last_hold_at'] = $now;
        }
        if ($settings['chance'] < 100 && random_int(1, 100) > $settings['chance']) {
            return null;
        }

        return [
            'kind' => 'stage',
            'run' => $state['run'],
            'step' => $state['step'],
            'scene' => $scene['scene'],
            'set' => $scene['set'],
            'stage' => $scene['stage'],
            'phase' => $scene['phase'],
            'count' => $state['count'],
            'created_at' => $now,
            'expires_at' => $now + self::STAGE_TTL_SECONDS,
            'hold' => $hold,
        ];
    }

    private static function applyReceipt(array &$state, array $wire, int $now): void
    {
        $receiptId = hash('sha256', implode("\0", [
            $wire['ticket'], $wire['turn'], (string) $wire['result'], $wire['reason'],
        ]));
        foreach ($state['receipts'] as $seen) {
            if (($seen['id'] ?? null) === $receiptId) {
                return;
            }
        }

        $pending = $state['pending'] ?? null;
        if (!is_array($pending) || ($pending['ticket'] ?? null) !== $wire['ticket']) {
            return;
        }
        $claimState = $pending['claim_state'] ?? null;
        $sameTurn = $claimState === 'claimed' && ($pending['turn_id'] ?? null) === $wire['turn'];
        $busyReason = in_array($wire['reason'], self::BUSY_REASONS, true);
        // A local refusal or failed transport can end a ticket before plugin.turn.requested.
        // Only a matching, already claimed UUID can record speech or retire an admitted turn.
        if (!$sameTurn && !($claimState === 'offered' && $wire['result'] <= 0)) {
            return;
        }

        $kind = $pending['kind'];
        $entry = [
            'id' => $receiptId,
            'ticket' => $wire['ticket'],
            'turn' => $wire['turn'],
            'result' => $wire['result'],
            'reason' => $wire['reason'],
            'at' => $now,
        ];

        if ($wire['result'] === 1) {
            $state['heard'] = min(2147483647, $state['heard'] + 1);
            $state['last'] = 'played';
            $state['lastKind'] = $kind;
            $state['last_style_order'] = $state['heard'];
            $state['last_purpose'] = $pending['purpose'] ?? $kind;
            if ($kind === 'stage') {
                $state['delivered_stage'] = ['purpose'=>$state['last_purpose'],'phase'=>$pending['phase'],
                    'phase_at'=>$pending['phase_at'] ?? $state['phase_at']];
            }
            if (is_array($pending['generated_style'] ?? null)) {
                $state['last_style'] = $pending['generated_style'];
            }
            $entry['heard_order'] = $state['heard'];
            self::saveReceipt($state, $entry);
            $state['pending'] = null;
            return;
        }

        self::saveReceipt($state, $entry);
        if ($wire['result'] === -1) {
            $state['last'] = 'failed';
            $state['lastKind'] = $kind;
            $state['pending'] = null;
            return;
        }

        if ($busyReason && self::ticketFresh($pending, $now) &&
            ($state['mode'] ?? null) === 0 && empty($pending['stale']) &&
            self::opportunityCurrent($pending, $state)) {
            $retry = self::asOpportunity($pending);
            $retry['refusals'] = min(3, 1 + ($pending['refusals'] ?? 0));
            self::enqueue($state, $retry, true);
            $state['last'] = 'busy';
            $state['lastKind'] = $kind;
        } else {
            $state['last'] = 'skipped';
            $state['lastKind'] = $kind;
        }
        $state['pending'] = null;
    }

    private static function saveReceipt(array &$state, array $entry): void
    {
        $state['receipts'][] = $entry;
        if (count($state['receipts']) > self::MAX_RECEIPTS) {
            $state['receipts'] = array_slice($state['receipts'], -self::MAX_RECEIPTS);
        }
    }

    private static function asOpportunity(array $pending): array
    {
        return [
            'kind' => $pending['kind'],
            'run' => $pending['run'],
            'step' => $pending['step'],
            'scene' => $pending['scene'],
            'set' => $pending['set'],
            'stage' => $pending['stage'],
            'phase' => $pending['phase'],
            'count' => $pending['count'],
            'created_at' => $pending['created_at'],
            'expires_at' => $pending['expires_at'],
            'hold' => $pending['hold'],
        ];
    }

    private static function applySettings(array &$state, array $settings, int $now): void
    {
        $state['queue'] = array_values(array_filter($state['queue'], static function (array $item) use ($settings, $now): bool {
            if (!self::ticketFresh($item, $now)) {
                return false;
            }
            return $item['kind'] === 'cry' ? $settings['cries'] : ($settings['reactions'] && $settings['chance'] > 0);
        }));

        $pending = $state['pending'] ?? null;
        if (!is_array($pending) || ($pending['claim_state'] ?? null) !== 'offered') {
            return;
        }
        $enabled = $pending['kind'] === 'cry' ? $settings['cries'] : ($settings['reactions'] && $settings['chance'] > 0);
        if (!$enabled || !self::ticketFresh($pending, $now) || !self::opportunityCurrent($pending, $state)) {
            $state['last'] = 'expired';
            $state['lastKind'] = $pending['kind'];
            $state['pending'] = null;
        }
    }

    private static function pruneOpportunities(array &$state, int $now): void
    {
        $state['queue'] = array_values(array_filter($state['queue'], static function (array $item) use ($state, $now): bool {
            if (!self::ticketFresh($item, $now)) {
                return false;
            }
            if ($item['kind'] === 'stage') {
                return ($item['phase'] ?? null) === ($state['phase'] ?? null);
            }
            return ($item['set'] ?? null) === ($state['set'] ?? null) &&
                is_int($item['count'] ?? null) && $item['count'] <= $state['count'];
        }));

        $pending = $state['pending'] ?? null;
        if (!is_array($pending)) {
            return;
        }
        if (($pending['claim_state'] ?? null) === 'claimed') {
            if ($pending['kind'] === 'stage' && ($pending['phase'] ?? null) !== $state['phase']) {
                $state['pending']['stale'] = true;
            }
            return;
        }
        if (!self::ticketFresh($pending, $now) || !self::opportunityCurrent($pending, $state)) {
            $state['last'] = 'expired';
            $state['lastKind'] = $pending['kind'];
            $state['pending'] = null;
            return;
        }
        if ($pending['kind'] === 'stage') {
            $state['pending']['scene'] = $state['scene'];
            $state['pending']['stage'] = $state['stage'];
            $state['pending']['phase'] = $state['phase'];
            $state['pending']['step'] = $state['step'];
        }
    }

    private static function enqueue(array &$state, array $event, bool $retry = false): void
    {
        $queue =& $state['queue'];
        if ($retry) {
            array_unshift($queue, $event);
        } else {
            $queue[] = $event;
        }
        if (count($queue) > self::MAX_QUEUE) {
            // Preserve the earliest counts, including a known unplayed retry.
            $stage = array_search('stage', array_column($queue, 'kind'), true);
            array_splice($queue, $stage === false ? -1 : $stage, 1);
        }
    }

    private static function issueNext(array &$state, int $now, ?callable $readGap): void
    {
        if (($state['mode'] ?? null) !== 0 || is_array($state['pending'] ?? null)) {
            return;
        }

        while ($state['queue'] !== []) {
            $kinds = array_column($state['queue'], 'kind');
            $cry = array_search('cry', $kinds, true);
            $stage = array_search('stage', $kinds, true);
            // Give an aging remark a slot after a delivered cry only when the next cry has time.
            $share = false;
            if ($stage !== false && $cry !== false && $state['last'] === 'played' && $state['lastKind'] === 'cry'
                && $now - $state['queue'][$stage]['created_at'] >= 5) {
                $gap = $readGap ? $readGap() : 30;
                $share = is_int($gap) && $gap >= 10 && $state['queue'][$cry]['expires_at'] - $now > $gap;
            }
            $event = array_splice($state['queue'], $cry === false || $share ? $stage : $cry, 1)[0];
            if (!self::ticketFresh($event, $now) || !self::opportunityCurrent($event, $state)) {
                $state['last'] = 'expired';
                $state['lastKind'] = $event['kind'];
                continue;
            }
            $state['pending'] = $event + [
                'ticket' => bin2hex(random_bytes(16)),
                'claim_state' => 'offered',
                'turn_id' => '',
                'generated_style' => null,
                'stale' => false,
            ];
            return;
        }
    }

    private static function opportunityCurrent(array $item, array $state): bool
    {
        if (($item['run'] ?? null) !== ($state['run'] ?? null) ||
            ($item['set'] ?? null) !== ($state['set'] ?? null)) {
            return false;
        }
        if (($item['kind'] ?? null) === 'stage') {
            return ($state['mode'] ?? null) === 0 &&
                ($item['phase'] ?? null) === ($state['phase'] ?? null);
        }
        return ($state['mode'] ?? null) === 0 &&
            is_int($item['count'] ?? null) && $item['count'] >= 1 &&
            $item['count'] <= ($state['count'] ?? -1);
    }

    private static function claimTimedOut(array $item, int $now): bool
    {
        return ($item['claim_state'] ?? null) === 'claimed'
            && $now - $item['claimed_at'] >= self::RECEIPT_TIMEOUT;
    }

    private static function ticketFresh(array $item, int $now): bool
    {
        $created = $item['created_at'] ?? null;
        $expires = $item['expires_at'] ?? null;
        return is_int($created) && is_int($expires) &&
            $now >= $created && $now <= $expires;
    }

    private static function snapshotFresh(array $state, int $now): bool
    {
        return is_int($state['at'] ?? null) &&
            $now >= $state['at'] && $now - $state['at'] <= self::ACTIVE_FRESH_SECONDS;
    }

    private static function contextFresh(array $state, int $now): bool
    {
        if (($state['mode'] ?? null) === 0) {
            return self::snapshotFresh($state, $now);
        }
        $ended = $state['ended_at'] ?? null;
        $until = $state['aftermath_until'] ?? null;
        return is_int($ended) && is_int($until) && $until > $ended &&
            $now >= $ended && $now <= $until;
    }

    private static function validTurnId(string $turnId): bool
    {
        return preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/i', $turnId) === 1;
    }

    private static function validState(array $state): bool
    {
        if ($state === []) {
            return true;
        }
        if (($state['v'] ?? null) !== self::VERSION ||
            !is_int($state['run'] ?? null) || $state['run'] < 1 ||
            !is_int($state['step'] ?? null) || $state['step'] < 1 ||
            !is_int($state['ref'] ?? null) || $state['ref'] === 0 ||
            !is_string($state['scene'] ?? null) || !is_int($state['count'] ?? null) || $state['count'] < 0 ||
            !in_array($state['mode'] ?? null, [0, 1, 2, 3, 4], true) ||
            (isset($state['recall_until']) && !is_int($state['recall_until'])) ||
            (isset($state['outcome']) && ($state['mode'] !== 4 || !in_array($state['outcome'], [1,2], true))) ||
            !is_int($state['at'] ?? null) || !is_int($state['phase_at'] ?? null) ||
            !is_int($state['heard'] ?? null) || $state['heard'] < 0 ||
            !is_int($state['last_style_order'] ?? null) || $state['last_style_order'] < 0 ||
            !in_array($state['last'] ?? null, ['none', 'busy', 'played', 'failed', 'skipped', 'expired'], true) ||
            !is_string($state['lastKind'] ?? null) || !in_array($state['lastKind'], ['', 'cry', 'stage'], true) ||
            !is_array($state['queue'] ?? null) || count($state['queue']) > self::MAX_QUEUE ||
            !is_array($state['receipts'] ?? null) || count($state['receipts']) > self::MAX_RECEIPTS ||
            !is_array($state['last_wire'] ?? null)) {
            return false;
        }
        $scene = Scene::parse($state['scene']);
        $lastWire = self::normalizeWire($state['last_wire']);
        if ($scene === null || $lastWire === null || !self::sameWire($state['last_wire'], $lastWire) ||
            $scene['set'] !== ($state['set'] ?? null) ||
            $scene['stage'] !== ($state['stage'] ?? null) || $scene['phase'] !== ($state['phase'] ?? null) ||
            $lastWire['run'] !== $state['run'] ||
            $lastWire['step'] !== $state['step'] ||
            $lastWire['ref'] !== $state['ref'] ||
            $lastWire['scene'] !== $state['scene'] ||
            $lastWire['count'] !== $state['count'] ||
            $lastWire['mode'] !== $state['mode']) {
            return false;
        }
        if (isset($state['pending']) && $state['pending'] !== null) {
            $pending = $state['pending'];
            if (!is_array($pending) || !in_array($pending['kind'] ?? null, ['cry', 'stage'], true) ||
                !is_string($pending['ticket'] ?? null) ||
                preg_match('/\A[a-f0-9]{32}\z/', $pending['ticket']) !== 1 ||
                !in_array($pending['claim_state'] ?? null, ['offered', 'claimed'], true) ||
                ($pending['claim_state'] === 'claimed' && !is_int($pending['claimed_at'] ?? null)) ||
                !is_int($pending['created_at'] ?? null) || !is_int($pending['expires_at'] ?? null) ||
                (($pending['claim_state'] ?? null) === 'claimed' &&
                    !self::validTurnId((string) ($pending['turn_id'] ?? ''))) ||
                (($pending['claim_state'] ?? null) === 'offered' && ($pending['turn_id'] ?? '') !== '')) {
                return false;
            }
        }
        foreach ($state['queue'] as $item) {
            if (!is_array($item) || !in_array($item['kind'] ?? null, ['cry', 'stage'], true) ||
                !is_int($item['run'] ?? null) || !is_string($item['set'] ?? null) ||
                !is_string($item['stage'] ?? null) || !is_string($item['phase'] ?? null) ||
                !is_int($item['count'] ?? null) || !is_int($item['created_at'] ?? null) ||
                !is_int($item['expires_at'] ?? null)) {
                return false;
            }
        }
        return true;
    }

    private static function response(?array $state, int $accepted, int $step, int $now): array
    {
        $ticket = '';
        $kind = '';
        $wait = 0;
        if ($accepted === 1 && is_array($state) && ($state['mode'] ?? null) === 0) {
            $wait = 5;
            $pending = $state['pending'] ?? null;
            if (is_array($pending) && ($pending['claim_state'] ?? null) === 'offered' &&
                self::ticketFresh($pending, $now) && self::opportunityCurrent($pending, $state)) {
                $ticket = $pending['ticket'];
                $kind = $pending['kind'];
                $wait = 1;
            }
        }
        return ['accepted' => $accepted, 'step' => max(0, $step), 'ticket' => $ticket, 'kind' => $kind, 'wait' => $wait];
    }
}





