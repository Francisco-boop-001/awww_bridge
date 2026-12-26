<?php
declare(strict_types=1);

namespace Awww\Estrus;

use Chim\Managers\PluginManager\Api\{Hooks, PluginContext, PluginRegistrar, PluginRoute};
use Chim\Managers\PluginManager\Api\Payload\{ApiResponse, SettingsChangedEvent};

/** Load-local consent and a separate, save-aware book of neutral agreements. */
class Promises
{
    private const KEY = 'promises_v1';
    private const DAY = 10_000_000; // SaveState.h GAMETS_PER_DAY
    private const NO = ['status'=>'unavailable'];

    public function __construct(private readonly PluginContext $host, private readonly Storage $store) {}

    public function register(PluginRegistrar $registrar): void
    {
        $registrar->route('POST', 'promises', $this->route(...));
        $registrar->on(Hooks::PLUGIN_SETTINGS_CHANGED, $this->settingsChanged(...));
    }

    public function settingsChanged(SettingsChangedEvent $change): void
    {
        if (!is_bool($change->new['promises'] ?? null)) {
            return;
        }
        $this->store->edit(function (array &$ledger) use ($change) {
            $ledger['promisesEnabled'] = $change->new['promises'];
            if (!$ledger['promisesEnabled']) {
                $this->forget($ledger);
            }
        });
    }

    /** Called under Storage::edit, like direct(). A separately authored CHIM task belongs to its editor. */
    public function forget(array &$ledger): void
    {
        if ($this->store->current($ledger)) {
            unset($ledger['agreementOffer'], $ledger['agreementClosed']);
            $this->host->saveStore()->delete(self::KEY);
        }
    }

    private function enabled(array $ledger): bool
    {
        return ($ledger['promisesEnabled'] ?? true) === true && $this->host->setting('promises') === true;
    }

    // Match PluginDataDAO::saveStoreSet's stamp. At a save's exact tick it would update that save in place.
    private function tick(array $ledger): ?int
    {
        $row = $this->host->database()->fetchOne(
            'SELECT p.playthrough_id, p.companion_comment_session AS session_id, '
            . 'COALESCE((SELECT MAX(e.gamets) FROM core_context_event e WHERE e.playthrough_id=p.playthrough_id), 0) AS gamets, '
            . 'GREATEST(COALESCE(p.last_loaded_gamets, 0), '
            . 'COALESCE((SELECT MAX(s.gamets) FROM core_save_point s WHERE s.playthrough_id=p.playthrough_id), 0)) AS cutoff '
            . 'FROM core_playthrough p WHERE p.active'
        );
        $now = (int)($row['gamets'] ?? 0);
        return Storage::matches($ledger, $row) && $now > (int)($row['cutoff'] ?? $now)
            && $now < intdiv(2147483647*self::DAY,1440) ? $now : null;
    }

    private function book(array $ledger): ?array
    {
        $book = $this->host->saveStore()->get(self::KEY, ['p'=>$ledger['p'],'rows'=>[]]);
        return is_array($book) && ($book['p'] ?? null) === $ledger['p'] && is_array($book['rows'] ?? null) ? $book : null;
    }

    private function save(array $ledger, array $book, int $id, int $ref): void
    {
        if (!$this->store->current($ledger) || $this->store->placed($ref) !== $id) {
            throw new LoadChanged();
        }
        $this->host->saveStore()->set(self::KEY, $book);
        // The store now holds CHIM's shared timeline lock. Roll back if a concurrent save or load won the race.
        if ($this->tick($ledger) === null) {
            throw new LoadChanged();
        }
    }

    private static function form(mixed $ref): bool
    {
        return is_int($ref) && $ref >= -2147483648 && $ref <= 2147483647 && $ref !== 0 && $ref !== 20
            && ($ref & 0xff000000) !== 0xff000000;
    }

    private function origin(string $rid, int $id): ?string
    {
        $actor = $this->store->actor($rid);
        return ($actor['characterId'] ?? null) === $id && is_string($actor['plugin'] ?? null) && $actor['plugin'] !== ''
            ? strtolower($actor['plugin']) : null;
    }

    /** A missing stop cannot veto an earlier agreement forever. Expiry itself never establishes a stop. */
    private static function available(array $ledger, int $id, string $rid): bool
    {
        if (!is_array($ledger['members'] ?? null)) {
            return false;
        }
        if (!array_key_exists($id, $ledger['members'])) {
            return ($ledger['current'] ?? null) !== $id; // Restored agreements can outlive the load-local ledger.
        }
        $member = $ledger['members'][$id];
        $state = $member['state'] ?? null;
        $mode = $member['mode'] ?? null;
        if (!is_array($state) || ($state['mode'] ?? null) !== $mode || ($member['rid'] ?? null) !== $rid
            || ($member['ref'] ?? null) !== Storage::signed($rid) || $member['ref'] !== ($state['ref'] ?? null)
            || ($member['run'] ?? null) !== ($state['run'] ?? null)) {
            return false;
        }
        if ($mode !== 0) {
            return in_array($mode, [1,2,3,4], true);
        }
        $at = $state['at'] ?? null;
        $now = time();
        // status() also returns null for an invalid record. First prove it was active at its own timestamp.
        return ($ledger['current'] ?? null) === $id && ($ledger['run'] ?? null) === ($member['run'] ?? null)
            && is_int($at) && $at > 0 && $at <= $now
            && (Encounter::status($state, $at)['active'] ?? false) && Encounter::status($state, $now) === null;
    }

    /** Only the next verified direct turn can use a due cue. Offering it never proves anyone spoke. */
    public function direct(array &$ledger, int $id, string $rid): string
    {
        if (!$this->enabled($ledger) || !preg_match('/\A[0-9A-F]{8}\z/', $rid)) {
            return '';
        }
        $book = $this->book($ledger);
        $row = $book['rows'][$id] ?? null;
        if (($row['state'] ?? null) !== 'open' || $row['rid'] !== $rid) {
            return '';
        }
        $ref = Storage::signed($rid);
        $now = $this->tick($ledger);
        if ($now === null || $now < $row['due'] || $now >= $row['due'] + 2*self::DAY
            || !self::form($ref) || $this->store->placed($ref) !== $id || $this->origin($rid,$id) !== $row['origin']
            || !self::available($ledger,$id,$rid)) {
            return '';
        }
        $book['rows'][$id]['state'] = 'reminded';
        $this->save($ledger, $book, $id, $ref);
        $topic = $row['topic'] === 'door' ? 'look over a doorway together in the agreed room' : 'meet for a quiet check-in';
        return "You agreed to $topic. The time has come. You may ask once if the player still wants to. "
            . 'Keep the reason private. You do not know whether anything was missed, discussed or repaired.';
    }

    public function route(PluginRoute $route): ApiResponse
    {
        if (!$route->fromGame()) {
            return new ApiResponse(403, ['error'=>'game_only']);
        }
        $b = strlen($route->body) <= 768 ? $route->json() : null;
        if (!is_array($b) || count($b) !== 7 || !in_array($b['op'] ?? null, ['agreement','follow_up','cancel_agreement','task'], true)
            || !self::form($b['ref'] ?? null) || !self::form($b['cell'] ?? null) || $b['cell'] === $b['ref']
            || in_array($b['door'] ?? null, [$b['ref'],$b['cell']], true)
            || !is_string($b['source'] ?? null) || !preg_match('/\A[^"\\\\\/\x00-\x1f]{1,200}\.es[mpl]\z/i', $b['source'])
            || (($b['door'] ?? null) !== 0 && ($b['op'] !== 'follow_up' || !self::form($b['door'] ?? null)))
            || !in_array($b['answer'] ?? null, [-1,0,1], true) || !is_string($b['ticket'] ?? null)
            || ($b['answer'] === -1 ? $b['ticket'] !== '' : !preg_match('/\A[0-9a-f]{32}\z/i', $b['ticket']))) {
            return new ApiResponse(200, self::NO);
        }
        $reply = $this->store->edit(function (array &$ledger) use ($route,$b) {
            if (!Storage::matches($ledger, $route->game) || !$this->enabled($ledger)) {
                return self::NO;
            }
            $id = $this->store->placed($b['ref']);
            $rid = sprintf('%08X', $b['ref'] & 0xffffffff);
            $book = $this->book($ledger);
            if ($id === null || $book === null || !self::available($ledger,$id,$rid)) {
                return self::NO;
            }
            $origin = $this->origin($rid,$id);
            $now = $this->tick($ledger);
            if ($origin === null || $now === null) {
                return ['status'=>'refresh'];
            }
            return $this->visit($ledger, $book, $b, $id, $rid, $origin, $now);
        });
        return new ApiResponse(200, $reply ?? self::NO);
    }

    private function visit(array &$ledger, array $book, array $b, int $id, string $rid, string $origin, int $now): array
    {
        $op = $b['op'];
        $source = strtolower($b['source']);
        $row = $book['rows'][$id] ?? null;
        if ($row && ($row['rid'] !== $rid || $row['origin'] !== $origin || $now < $row['due']-self::DAY)) {
            return self::NO;
        }
        $active = $row && in_array($row['state'], ['open','reminded'], true) && $now < $row['due'] + 2*self::DAY;
        $run = 0;
        if ($op === 'agreement') {
            $field = $ledger['field'][$id] ?? null;
            $member = $ledger['members'][$id] ?? null;
            $run = $field['run'] ?? null;
            if ($active || !is_int($run) || $run < 1 || ($ledger['agreementClosed'][$id] ?? null) === $run
                || ($field['rid'] ?? null) !== $rid || ($member['rid'] ?? null) !== $rid || ($member['run'] ?? null) !== $run
                || !in_array($member['mode'] ?? null, [1,2,4], true) || !is_int($field['expires'] ?? null) || $field['expires'] <= time()
                || !in_array($field['choice'] ?? null,['check_exit','talk_later'],true)) {
                return self::NO;
            }
            $topic = $field['choice'] === 'check_exit' ? 'door' : 'meeting';
        } else {
            if (!$active || ($op === 'task' && isset($row['task']))) {
                return self::NO;
            }
            $topic = $row['topic'];
            if ($op === 'follow_up') {
                if ($now < $row['due']) {
                    return ['status'=>'early'];
                }
                if ($topic === 'door' && ($b['cell'] !== $row['cell'] || $source !== $row['source'] || $b['door'] === 0)) {
                    return ['status'=>'door_needed'];
                }
            }
        }

        // One quest can have only one pending confirmation. Bind the exact action and both observations.
        $offer = [$op,$id,$rid,$origin,$run,$topic,$b['cell'],$source,$b['door'],$row['due'] ?? 0];
        if ($b['answer'] === -1) {
            $ticket = bin2hex(random_bytes(16));
            $ledger['agreementOffer'] = ['ticket'=>$ticket,'until'=>time()+45,'facts'=>$offer];
            return ['status'=>'ask','ticket'=>$ticket,'topic'=>$topic,'minute'=>intdiv($now*1440,self::DAY)];
        }
        $pending = $ledger['agreementOffer'] ?? null;
        if (($pending['ticket'] ?? null) !== strtolower($b['ticket']) || $pending['until'] < time() || $pending['facts'] !== $offer) {
            return self::NO;
        }
        unset($ledger['agreementOffer']);
        if ($op === 'agreement') {
            $ledger['agreementClosed'] = array_intersect_key($ledger['agreementClosed'] ?? [], $ledger['members']);
            $ledger['agreementClosed'][$id] = $run;
        }
        if ($b['answer'] === 0) {
            return ['status'=>$op === 'agreement' ? 'closed' : 'unchanged'];
        }

        if ($op === 'agreement') {
            foreach ($book['rows'] as $key=>$old) {
                if ($old['state'] === 'done' || $now >= $old['due'] + 2*self::DAY) {
                    unset($book['rows'][$key]);
                }
            }
            if (count($book['rows']) >= 32) {
                return self::NO;
            }
            $book['rows'][$id] = ['rid'=>$rid,'origin'=>$origin,'topic'=>$topic,'due'=>$now+self::DAY,'state'=>'open']
                + ($topic === 'door' ? ['cell'=>$b['cell'],'source'=>$source] : []);
            $answer = ['status'=>'saved'];
        } elseif ($op === 'cancel_agreement') {
            unset($book['rows'][$id]);
            $answer = ['status'=>'closed','task'=>isset($row['task']) ? 'review' : 'none'];
        } elseif ($op === 'task') {
            $link = $this->assign($ledger,$id,$b['ref'],$topic);
            if ($link === null) {
                return ['status'=>'task_refused'];
            }
            $book['rows'][$id]['task'] = $link;
            $answer = ['status'=>'task_saved'];
        } else {
            $book['rows'][$id]['state'] = 'done';
            $progress = isset($row['task']) ? $this->finish($ledger,$id,$b['ref'],$row) : 'none';
            $answer = ['status'=>$topic . '_note','task'=>$progress];
        }
        $this->save($ledger, $book, $id, $b['ref']);
        return $answer;
    }

    /** @return \Chim\Managers\PluginManager\Api\Core\NpcTasks */
    protected function tasks(): object
    {
        return $this->host->core()->tasks();
    }

    private static function reminder(string $topic): string
    {
        return $topic === 'door' ? 'Look over a doorway together.' : 'Meet for a quiet check-in.';
    }

    private function taskList(array $ledger, int $id, int $ref): ?array
    {
        // list() takes the shared control lock and returns a fresh completion witness.
        $list = $this->tasks()->list($id);
        return ($list['witness']['playthrough_id'] ?? null) === $ledger['p'] && ($list['playthrough_id'] ?? null) === $ledger['p']
            && ($list['truncated'] ?? true) === false && is_array($list['tasks'] ?? null)
            && $this->store->current($ledger) && $this->store->placed($ref) === $id ? $list : null;
    }

    private static function owned(array $task, string $p, int $id, string $text): bool
    {
        return ($task['playthrough_id'] ?? null) === $p && ($task['character_id'] ?? null) === $id
            && ($task['state'] ?? null) === 'assigned' && ($task['format_version'] ?? null) === 1
            && ($task['task']['kind'] ?? null) === 'reminder' && ($task['task']['text'] ?? null) === $text;
    }

    private function assign(array $ledger, int $id, int $ref, string $topic): ?array
    {
        $list = $this->taskList($ledger,$id,$ref);
        if (!$list) {
            return null;
        }
        $text = self::reminder($topic);
        foreach ($list['tasks'] as $old) {
            // Assignments outlive a rewind. Never adopt a similar task or duplicate it.
            if (($old['task']['text'] ?? null) === $text) {
                return null;
            }
        }
        $reply = $this->tasks()->assign($id, ['format_version'=>1,'kind'=>'reminder','text'=>$text]);
        $task = $reply['task'] ?? [];
        if (($reply['outcome'] ?? null) === 'rejected') {
            return null;
        }
        if (($reply['outcome'] ?? null) !== 'accepted' || ($reply['changed'] ?? null) !== true
            || !self::owned($task,$ledger['p'],$id,$text) || ($task['progress']['state'] ?? null) !== 'open'
            || ($task['revision'] ?? null) !== 1 || !is_string($task['task_id'] ?? null) || $task['task_id'] === '') {
            // The native DAO shares the current transaction. Do not commit an orphaned assignment.
            throw new \UnexpectedValueException('Unverifiable task receipt.');
        }
        return ['id'=>$task['task_id'],'revision'=>$task['revision']];
    }

    private function finish(array $ledger, int $id, int $ref, array $row): string
    {
        $list = $this->taskList($ledger,$id,$ref);
        $link = $row['task'];
        $text = self::reminder($row['topic']);
        foreach ($list['tasks'] ?? [] as $task) {
            if (($task['task_id'] ?? null) !== $link['id'] || ($task['revision'] ?? null) !== $link['revision']
                || !self::owned($task,$ledger['p'],$id,$text) || ($task['progress']['state'] ?? null) !== 'open') {
                continue;
            }
            $reply = $this->tasks()->complete($link['id'],$id,$link['revision'],$list['witness']);
            $done = $reply['task'] ?? [];
            if (($reply['outcome'] ?? null) === 'accepted' && ($done['task_id'] ?? null) === $link['id']
                && self::owned($done,$ledger['p'],$id,$text) && ($done['revision'] ?? null) === $link['revision']
                && ($done['progress']['state'] ?? null) === 'completed'
                && ($done['progress']['definition_revision'] ?? null) === $link['revision']) {
                return 'completed';
            }
        }
        return 'review'; // No automatic retry on a missing or conflicting receipt.
    }
}

