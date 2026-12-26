<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/CHIM/Plugins/awww-bridge/web/render.php';

function uiCheck(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$dto = [
    'version' => 1,
    'title' => 'Awww <b>Journal</b>',
    'summary' => 'Recorded <script>alert("summary")</script>',
    'items' => [
        ['title' => '<img src=x onerror=alert(1)>', 'detail' => '<script>alert("detail")</script>', 'characterId' => 41, 'gamets' => 123],
        ['title' => 'Another scene', 'detail' => 'Second observation', 'characterId' => 41],
        ['title' => 'Other character', 'detail' => 'Third observation', 'characterId' => 99],
    ],
];

$whole = awwwJournalRender($dto, null, true, '/ui/plugin/awww-bridge/web/');
uiCheck(str_contains($whole, 'Awww &lt;b&gt;Journal&lt;/b&gt;'), 'title must be escaped');
uiCheck(str_contains($whole, '&lt;script&gt;alert(&quot;summary&quot;)&lt;/script&gt;'), 'summary must be escaped');
uiCheck(str_contains($whole, '&lt;img src=x onerror=alert(1)&gt;'), 'item title must be escaped');
uiCheck(str_contains($whole, '&lt;script&gt;alert(&quot;detail&quot;)&lt;/script&gt;'), 'item detail must be escaped');
uiCheck(!str_contains($whole, '<img src=x'), 'raw HTML must not reach the page');
uiCheck(substr_count($whole, 'value="41"') === 1, 'character selector must de-duplicate native IDs');
uiCheck(substr_count($whole, 'value="99"') === 1, 'character selector must include each native ID');
uiCheck(str_contains($whole, 'Past observation'), 'history must be labeled as a past observation');
uiCheck(str_contains($whole, 'journal entry does not verify which actor currently holds it'), 'FF identity limit must be clear');
uiCheck(!str_contains($whole, 'In-game time 123'), 'raw game ticks must not be shown as dates');

$indexed = awwwJournalRender($dto + ['actors' => [
    ['characterId' => 41, 'label' => 'Stable <NPC>'],
    ['characterId' => 100, 'label' => 'Stable <NPC>'],
]], null, true, '/ui/plugin/awww-bridge/web/');
uiCheck(str_contains($indexed, 'value="100">Stable &lt;NPC&gt; · CHIM character #100'), 'show the stable actor beyond the visible cards');
uiCheck(str_contains($indexed, 'value="41">Stable &lt;NPC&gt; · CHIM character #41'), 'distinguish same-name actors by ID');
uiCheck(!str_contains($indexed, 'value="99"'), 'the authoritative index must govern the choices');

$npc = awwwJournalRender($dto, 41, false, '/ui/plugin/awww-bridge/web/');
uiCheck(!str_contains($npc, '<form'), 'NPC tab must not expose the whole-journal filter');
uiCheck(str_contains($npc, 'CHIM character #41'), 'NPC tab must show its exact CHIM character ID');
uiCheck(!str_contains($npc, 'Other character'), 'NPC tab must hide records for other character IDs');

$empty = awwwJournalRender(['version' => 1, 'title' => 'Awww! Journal', 'summary' => 'No active save.', 'items' => []], null, true, '');
uiCheck(str_contains($empty, 'No Awww! scenes are recorded for this scope yet.'), 'empty journal message must render');

fwrite(STDOUT, "ui_render_test: ok\n");
