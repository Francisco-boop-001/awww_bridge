<?php

/**
 * The Awww! Memory page at /ui/plugin/awww-bridge/web/: the NPCs that remember Awww! scenes in the loaded save, with
 * buttons that clear one NPC's memory or everyone's. The settings are drawn by Server Plugins and the in-game Plugins
 * window from plugin.json. The buttons call the plugin's DELETE memory routes under $web->apiBase, a path on the
 * address the browser already uses, so the page works from any machine that reaches chim.
 */
declare(strict_types=1);

use AwwwBridge\AwwwBridgePlugin;
use Chim\Managers\PluginManager\Api\PluginContext;
use Chim\Managers\PluginManager\Api\PluginWebRequest;

/** @var PluginWebRequest $web */
/** @var PluginContext $context */

$rows = AwwwBridgePlugin::remembered($context);
$h = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<section class="awww-bridge-page" data-api-base="<?= $h($web->apiBase) ?>">
    <p>Loading an older save brings back the memory that save had.</p>
    <table>
        <thead><tr><th scope="col">NPC</th><th scope="col">Scenes</th><th scope="col">Last Time</th><th scope="col"></th></tr></thead>
        <tbody>
        <?php foreach ($rows as $row): ?>
            <tr>
                <td><?= $h($row['name']) ?></td>
                <td><?= (int) $row['scenes'] ?></td>
                <td><?= $h($row['last_end'] === 'left' ? ($row['last_mood'] === '' ? 'Left' : ucfirst($row['last_mood'])) : 'Had enough') ?></td>
                <td><button type="button" data-forget="<?= (int) $row['characterId'] ?>">Forget</button></td>
            </tr>
        <?php endforeach; ?>
        <?php if ($rows === []): ?>
            <tr><td colspan="4">No NPC remembers an Awww! scene in this save.</td></tr>
        <?php endif; ?>
        </tbody>
    </table>
    <?php if ($rows !== []): ?>
        <p><button type="button" data-forget="">Forget All Awww! Memory</button></p>
    <?php endif; ?>
    <p data-status role="status"></p>
</section>
<script>
(() => {
    const root = document.querySelector('.awww-bridge-page');
    const status = root.querySelector('[data-status]');
    root.querySelectorAll('[data-forget]').forEach((button) => button.addEventListener('click', async () => {
        const id = button.dataset.forget;
        const response = await fetch(root.dataset.apiBase + 'memory' + (id === '' ? '' : '/' + id), {
            method: 'DELETE',
            headers: {Accept: 'application/json'},
        }).catch(() => null);
        if (response && response.ok) {
            window.location.reload();
            return;
        }
        status.textContent = 'The memory could not be cleared.';
    }));
})();
</script>
