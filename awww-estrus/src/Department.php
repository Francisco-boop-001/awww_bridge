<?php
declare(strict_types=1);

namespace Awww\Estrus;

/** Deliberately expose no mutating methods on this optional service. */
final class Department
{
    public function __construct(private readonly Storage $store) {}

    public function overview(array $scope): array
    {
        $empty = ['version'=>1, 'title'=>'Awww! · Estrus', 'summary'=>'No current activity.', 'items'=>[]];
        $id = $scope['characterId'] ?? null;
        if (!array_key_exists('characterId', $scope) || ($id !== null && (!is_int($id) || $id <= 0))) {
            return $empty;
        }
        $ledger = $this->store->read();
        if (!$ledger || ($scope['playthroughId'] ?? null) !== $ledger['p'] || ($scope['sessionId'] ?? null) !== $ledger['s']) {
            return $empty;
        }
        $party = $id === null ? array_column($this->store->party(), 'rid', 'characterId') : [];
        $items = [];
        $active = $finished = $heard = $pending = 0;
        $now = time();
        foreach (array_reverse($ledger['members'], true) as $character => $row) {
            // An FF row cannot name the same instance without its own per-turn proof.
            if (str_starts_with($row['rid'], 'FF')) {
                continue;
            }
            if ($id === null ? strtoupper($party[$character] ?? '') !== $row['rid'] : $id !== $character) {
                continue;
            }
            $stats = Encounter::status($row['state'], $now);
            if ($stats === null || $this->store->resolve($row['rid']) !== $character) {
                continue;
            }
            if ($id === null) {
                $active += (int)$stats['active'];
                $finished += (int)!$stats['active'];
                $heard += $stats['heard'];
                $pending += $stats['pending'];
                continue;
            }
            $items[] = [
                'characterId' => $character,
                'title' => $stats['active'] ? 'Scene in progress' : 'Scene finished',
                'detail' => sprintf('%d %s delivered · %d waiting', $stats['heard'],
                    $stats['heard'] === 1 ? 'line' : 'lines', $stats['pending']),
            ];
            break;
        }
        if ($id === null && $active + $finished > 0) {
            $items[] = [
                'title' => 'Party totals',
                'detail' => sprintf('%d active · %d finished · %d delivered · %d waiting', $active, $finished, $heard, $pending),
            ];
        }
        if (!$items || !$this->store->current($ledger)) {
            return $empty;
        }
        return ['summary'=>'Voice or text delivery reported by the game.', 'items'=>$items] + $empty;
    }
}
