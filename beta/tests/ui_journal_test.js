'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const betaRoot = path.resolve(__dirname, '..');
const pluginRoot = path.join(betaRoot, 'CHIM', 'Plugins', 'awww-bridge');
const page = fs.readFileSync(path.join(pluginRoot, 'ingame', 'index.html'), 'utf8');
const script = fs.readFileSync(path.join(pluginRoot, 'web', 'journal.js'), 'utf8');
const webIndex = fs.readFileSync(path.join(pluginRoot, 'web', 'index.php'), 'utf8');

assert.match(page, /PrismaUI\/views\/CHIM\/plugin_bridge\.js/);
assert.match(page, /data-mode="game"/);
assert.doesNotMatch(script, /\binnerHTML\b|\bfetch\s*\(|XMLHttpRequest|setInterval\s*\(/);
assert.doesNotMatch(webIndex, /callRoute\s*\(|\bfetch\s*\(/);
assert.match(webIndex, /DepartmentOverview\(\$context\)\)->webOverview\(\$characterId\)/);

class Element {
    constructor(tagName, id = '') {
        this.tagName = tagName;
        this.id = id;
        this.children = [];
        this.listeners = Object.create(null);
        this.dataset = {};
        this.textContent = '';
        this.value = '';
        this.disabled = false;
        this.className = '';
        this.parentNode = null;
    }

    get firstChild() {
        return this.children[0] || null;
    }

    appendChild(child) {
        child.parentNode = this;
        this.children.push(child);
        return child;
    }

    removeChild(child) {
        const index = this.children.indexOf(child);
        if (index >= 0) {
            this.children.splice(index, 1);
            child.parentNode = null;
        }
        return child;
    }

    addEventListener(name, callback) {
        this.listeners[name] = callback;
    }

    fire(name) {
        if (this.listeners[name]) {
            this.listeners[name]({target: this});
        }
    }
}

function makeHarness(route) {
    const elements = Object.create(null);
    ['journal-title', 'journal-summary', 'journal-status', 'journal-items', 'journal-filter', 'journal-load']
        .forEach((id) => { elements[id] = new Element(id === 'journal-filter' ? 'select' : 'div', id); });
    const calls = [];
    const document = {
        body: {dataset: {mode: 'game'}},
        getElementById(id) { return elements[id] || null; },
        createElement(tagName) { return new Element(tagName); },
    };
    const window = {
        chimPlugin: {
            callRoute(method, pathName, options) {
                calls.push({method, pathName, options});
                return Promise.resolve(route(calls.length, options));
            },
        },
    };
    vm.runInNewContext(script, {document, window, Promise, Number, String, Object, Math});
    return {elements, calls};
}

const all = {
    version: 1,
    title: 'Awww! <Journal>',
    summary: 'Past scenes for the selected CHIM scope.',
    items: [
        {title: '<script>not markup</script>', detail: 'Pat recorded.', characterId: 41, gamets: 123},
        {title: 'Another scene', detail: 'Also recorded.', characterId: 41},
        {title: 'Other actor', detail: 'A separate profile.', characterId: 99},
    ],
};

const tick = () => new Promise((resolve) => setImmediate(resolve));

async function main() {
    let harness = makeHarness(() => ({httpStatus: 200, routeStatus: 200, body: all}));
    await tick();
    assert.equal(harness.calls.length, 1, 'the native page should make one initial read');
    assert.equal(harness.calls[0].method, 'GET');
    assert.equal(harness.calls[0].pathName, 'journal');
    assert.equal(harness.calls[0].options.query, null, 'the initial read should request the whole journal');
    assert.equal(harness.elements['journal-title'].textContent, 'Awww! <Journal>', 'untrusted text should stay text');
    assert.equal(harness.elements['journal-items'].children.length, 3);
    assert.equal(harness.elements['journal-items'].children[0].children[3].textContent, 'CHIM character #41');
    assert.doesNotMatch(harness.elements['journal-items'].children[0].children.map((child) => child.textContent).join(' '), /123/,
        'raw game ticks should not be shown as dates');

    const options = harness.elements['journal-filter'].children;
    assert.deepEqual(options.map((option) => option.value), ['', '41', '99'], 'actor choices must use unique native IDs');
    harness.elements['journal-filter'].value = '41';
    harness.elements['journal-filter'].fire('change');
    assert.equal(harness.calls.length, 1, 'changing the selector must not make a background call');
    assert.equal(harness.elements['journal-items'].children.length, 0, 'records for the previous selection must be hidden');
    harness.elements['journal-load'].fire('click');
    await tick();
    assert.equal(harness.calls.length, 2);
    assert.equal(harness.calls[1].options.query.characterId, '41');
    assert.equal(Object.keys(harness.calls[1].options.query).length, 1, 'the filter should send only its selected native ID');
    assert.equal(harness.elements['journal-items'].children.length, 2, 'filtered view must hide entries for other character IDs');

    harness = makeHarness(() => null);
    await tick();
    assert.match(harness.elements['journal-status'].textContent, /No response from CHIM/);
    assert.match(harness.elements['journal-summary'].textContent, /No response from CHIM/);

    harness = makeHarness(() => ({httpStatus: 200, routeStatus: 409, body: {error: 'private detail'}}));
    await tick();
    assert.match(harness.elements['journal-status'].textContent, /no save is active/);
    assert.doesNotMatch(harness.elements['journal-status'].textContent, /private detail/);

    harness = makeHarness(() => ({httpStatus: 200, routeStatus: 200, body: {version: 1, title: 'Awww! Journal', summary: 'Empty.', items: []}}));
    await tick();
    assert.match(harness.elements['journal-status'].textContent, /No recorded scenes/);
    assert.equal(harness.elements['journal-items'].children.length, 1);

    // Request 41 first. Switch to 99 before 41 appears, then resolve the old answer.
    let finishOld;
    let finishCurrent;
    harness = makeHarness((call) => {
        if (call === 1) return {httpStatus: 200, routeStatus: 200, body: all};
        if (call === 2) return new Promise((resolve) => { finishOld = resolve; });
        return new Promise((resolve) => { finishCurrent = resolve; });
    });
    await tick();
    const filter = harness.elements['journal-filter'];
    const button = harness.elements['journal-load'];
    filter.value = '41';
    button.fire('click');
    filter.value = '99';
    filter.fire('change');
    assert.equal(button.disabled, false);
    button.fire('click');
    finishOld({httpStatus: 200, routeStatus: 200, body: all});
    await tick();
    assert.equal(filter.value, '99');
    assert.equal(harness.elements['journal-items'].children.length, 0, 'stale success cannot show 41 while 99 is selected');
    assert.equal(button.disabled, true, 'stale success cannot clear the newest request state');
    finishCurrent({httpStatus: 200, routeStatus: 200, body: all});
    await tick();
    assert.equal(harness.elements['journal-items'].children.length, 1);
    assert.equal(harness.elements['journal-items'].children[0].children[3].textContent, 'CHIM character #99');

    const newer = {
        ...all,
        items: all.items.slice(0, 1),
        actors: [{characterId: 41, label: 'One'}, {characterId: 99, label: 'Other'}, {characterId: 100, label: 'Outside the visible cards'}],
    };
    harness = makeHarness((call) => ({httpStatus: 200, routeStatus: 200, body: call === 1 ? all : newer}));
    await tick();
    harness.elements['journal-load'].fire('click');
    await tick();
    assert.deepEqual(harness.elements['journal-filter'].children.map((option) => option.value), ['', '41', '99', '100']);
    assert.equal(harness.elements['journal-filter'].children.at(-1).textContent, 'Outside the visible cards · CHIM character #100');

    const fullIndex = Array.from({length: 112}, (_, i) => ({characterId: i + 1, label: 'Stable actor'}));
    harness = makeHarness(() => ({httpStatus: 200, routeStatus: 200, body: {...all, actors: fullIndex}}));
    await tick();
    assert.equal(harness.elements['journal-filter'].children.length, 113);
    assert.equal(harness.elements['journal-filter'].children.at(-1).value, '112');

    for (const [httpStatus, message] of [[404, /journal is unavailable/], [409, /no save is active/], [0, /No response from CHIM/]]) {
        harness = makeHarness(() => ({httpStatus, routeStatus: 0, body: {error: 'private text'}}));
        await tick();
        assert.match(harness.elements['journal-status'].textContent, message);
        assert.doesNotMatch(harness.elements['journal-status'].textContent, /private text/);
    }
    harness = makeHarness(() => ({httpStatus: 200, routeStatus: 409, body: {reason: 'save_witness_pending'}}));
    await tick();
    assert.match(harness.elements['journal-status'].textContent, /Waiting for Skyrim/);

    process.stdout.write('ui_journal_test: ok\n');
}

main().catch((error) => {
    process.stderr.write(String(error.stack || error) + '\n');
    process.exitCode = 1;
});
