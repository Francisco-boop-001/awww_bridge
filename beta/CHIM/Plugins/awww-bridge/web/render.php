<?php
declare(strict_types=1);

/** @param array<string, mixed> $overview */
function awwwJournalRender(array $overview, ?int $selectedCharacterId, bool $showFilter, string $assetBase): string
{
    $escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    if (($overview['version'] ?? null) !== 1 || !is_string($overview['title'] ?? null) ||
        !is_string($overview['summary'] ?? null) || !is_array($overview['items'] ?? null)) {
        $overview = [
            'version' => 1,
            'title' => 'Awww! Journal',
            'summary' => 'The Awww! journal is unavailable right now.',
            'items' => [],
        ];
    }
    $title = is_string($overview['title'] ?? null) ? $overview['title'] : 'Awww! Journal';
    $summary = is_string($overview['summary'] ?? null) ? $overview['summary'] : 'The Awww! journal is unavailable.';
    $items = array_values(array_filter($overview['items'], static function (mixed $item) use ($selectedCharacterId): bool {
        return is_array($item) && ($selectedCharacterId === null || ($item['characterId'] ?? null) === $selectedCharacterId);
    }));
    $items = array_slice($items, 0, 12);
    $actors = [];
    $choices = is_array($overview['actors'] ?? null) ? $overview['actors'] : $items;
    foreach ($choices as $choice) {
        $id = is_array($choice) ? ($choice['characterId'] ?? null) : null;
        if (is_int($id) && $id > 0) {
            $actors[$id] = is_string($choice['label'] ?? null) ? $choice['label'] : '';
        }
    }
    ksort($actors, SORT_NUMERIC);
    $assetBase = rtrim($assetBase, '/\\');
    $stylesheet = $assetBase === '' ? 'journal.css' : $assetBase . '/journal.css';

    ob_start();
    ?>
    <link rel="stylesheet" href="<?= $escape($stylesheet) ?>">
    <section class="awww-journal" aria-labelledby="awww-journal-title">
        <h1 id="awww-journal-title"><?= $escape($title) ?></h1>
        <p><?= $escape($summary) ?></p>
        <p class="awww-journal__identity-note">
            These are past observations linked to CHIM character records. An FF runtime reference can be reused;
            a journal entry does not verify which actor currently holds it.
        </p>
        <?php if ($showFilter): ?>
            <form class="awww-journal__filter" method="get">
                <label for="awww-character-id">Filter by CHIM character ID</label>
                <select id="awww-character-id" name="character_id">
                    <option value="">All recorded characters</option>
                    <?php foreach ($actors as $id => $label): ?>
                        <option value="<?= (int) $id ?>"><?= $label === '' ? '' : $escape($label) . ' · ' ?>CHIM character #<?= (int) $id ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="submit">Show journal</button>
            </form>
        <?php elseif ($selectedCharacterId !== null): ?>
            <p class="awww-journal__meta">CHIM character #<?= (int) $selectedCharacterId ?></p>
        <?php endif; ?>
        <h2>Recorded scenes</h2>
        <ol class="awww-journal__items">
            <?php foreach ($items as $item): ?>
                <?php if (!is_array($item)) { continue; } ?>
                <li class="awww-journal__item">
                    <p class="awww-journal__kind">Past observation</p>
                    <h3><?= $escape(is_string($item['title'] ?? null) ? $item['title'] : 'Awww! scene') ?></h3>
                    <p><?= $escape(is_string($item['detail'] ?? null) ? $item['detail'] : '') ?></p>
                    <?php if (is_int($item['characterId'] ?? null) && $item['characterId'] > 0): ?>
                        <p class="awww-journal__meta">CHIM character #<?= (int) $item['characterId'] ?></p>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
            <?php if ($items === []): ?>
                <li class="awww-journal__empty">No Awww! scenes are recorded for this scope yet.</li>
            <?php endif; ?>
        </ol>
    </section>
    <?php
    return (string) ob_get_clean();
}
