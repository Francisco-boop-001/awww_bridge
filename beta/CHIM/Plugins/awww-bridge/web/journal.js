(function () {
    'use strict';

    var title = document.getElementById('journal-title');
    var summary = document.getElementById('journal-summary');
    var status = document.getElementById('journal-status');
    var list = document.getElementById('journal-items');
    var filter = document.getElementById('journal-filter');
    var loadButton = document.getElementById('journal-load');

    if (!title || !summary || !status || !list || !filter || !loadButton) {
        return;
    }

    var requestSerial = 0;

    function safeText(value, limit) {
        return typeof value === 'string' ? value.slice(0, limit) : '';
    }

    function isCharacterId(value) {
        return Number.isSafeInteger(value) && value > 0;
    }

    function makeTextElement(tagName, className, text) {
        var element = document.createElement(tagName);
        if (className) {
            element.className = className;
        }
        element.textContent = text;
        return element;
    }

    function clearChildren(element) {
        while (element.firstChild) {
            element.removeChild(element.firstChild);
        }
    }

    function validOverview(value) {
        return value && value.version === 1 && typeof value.title === 'string' &&
            typeof value.summary === 'string' && Array.isArray(value.items);
    }

    function addCharacterChoices(overview) {
        var selected = filter.value;
        var ids = [];
        var seen = Object.create(null);

        var choices = Array.isArray(overview.actors) ? overview.actors.slice(0, 112) : overview.items.slice(0, 12);
        choices.forEach(function (item) {
            if (item && isCharacterId(item.characterId) && !seen[item.characterId]) {
                seen[item.characterId] = true;
                ids.push({id: item.characterId, label: safeText(item.label, 80)});
            }
        });
        ids.sort(function (left, right) { return left.id - right.id; });

        clearChildren(filter);
        var all = document.createElement('option');
        all.value = '';
        all.textContent = 'All recorded characters';
        filter.appendChild(all);

        ids.forEach(function (choice) {
            var option = document.createElement('option');
            option.value = String(choice.id);
            option.textContent = (choice.label ? choice.label + ' · ' : '') + 'CHIM character #' + String(choice.id);
            filter.appendChild(option);
        });

        filter.value = ids.some(function (choice) { return String(choice.id) === selected; }) ? selected : '';
    }

    function render(overview, selectedCharacterId) {
        if (!validOverview(overview)) {
            title.textContent = 'Awww! Journal';
            summary.textContent = 'The journal response was incomplete.';
            clearChildren(list);
            return -1;
        }

        title.textContent = safeText(overview.title, 100) || 'Awww! Journal';
        summary.textContent = safeText(overview.summary, 600);
        clearChildren(list);

        var items = overview.items.slice(0, 12).filter(function (item) {
            return item && typeof item === 'object' &&
                (selectedCharacterId === null || item.characterId === selectedCharacterId);
        });
        if (items.length === 0) {
            list.appendChild(makeTextElement('li', 'awww-journal__empty', 'No Awww! scenes are recorded for this scope yet.'));
            return 0;
        }

        items.forEach(function (item) {
            var row = document.createElement('li');
            row.className = 'awww-journal__item';
            row.appendChild(makeTextElement('p', 'awww-journal__kind', 'Past observation'));
            row.appendChild(makeTextElement('h3', '', safeText(item.title, 120) || 'Awww! scene'));
            row.appendChild(makeTextElement('p', '', safeText(item.detail, 800)));

            var metadata = [];
            if (isCharacterId(item.characterId)) {
                metadata.push('CHIM character #' + String(item.characterId));
            }
            if (metadata.length > 0) {
                row.appendChild(makeTextElement('p', 'awww-journal__meta', metadata.join(' · ')));
            }
            list.appendChild(row);
        });
        return items.length;
    }

    function setStatus(message) {
        status.textContent = message;
    }

    function routeFailure(answer) {
        if (!answer || answer.httpStatus === 0) {
            return 'No response from CHIM. Check the server connection, then reopen this page.';
        }
        var code = answer.httpStatus === 200 ? answer.routeStatus : answer.httpStatus;
        if (code === 409) {
            if (answer.body && answer.body.reason === 'save_witness_pending') {
                return 'Waiting for Skyrim to report the loaded save. Try Show journal again shortly.';
            }
            return 'The current CHIM load changed or no save is active. Load a save and reopen this page.';
        }
        if (code === 404) {
            return 'The Awww! journal is unavailable. Check that awww-bridge is enabled.';
        }
        return 'CHIM could not load this journal.';
    }

    function loadJournal(characterId) {
        var bridge = window.chimPlugin;
        if (!bridge || typeof bridge.callRoute !== 'function') {
            setStatus('Open this page in CHIM’s Plugins window to load the journal.');
            return;
        }

        var serial = ++requestSerial;
        var selection = characterId === null ? '' : String(characterId);
        function isCurrent() {
            return serial === requestSerial && filter.value === selection;
        }
        function showFailure(answer) {
            if (isCurrent()) {
                loadButton.disabled = false;
                var failed = routeFailure(answer);
                summary.textContent = failed;
                setStatus(failed);
                clearChildren(list);
            }
        }

        loadButton.disabled = true;
        setStatus('Loading recorded scenes…');
        summary.textContent = 'Loading the selected journal…';
        clearChildren(list);
        var query = characterId === null ? null : {characterId: selection};
        var request;
        try {
            request = bridge.callRoute('GET', 'journal', {query: query});
        } catch (error) {
            showFailure(null);
            return;
        }

        Promise.resolve(request).then(function (answer) {
            if (!isCurrent()) {
                return;
            }
            if (!answer || answer.httpStatus !== 200 || answer.routeStatus !== 200) {
                showFailure(answer);
                return;
            }
            loadButton.disabled = false;
            var count = render(answer.body, characterId);
            if (count < 0) {
                setStatus('The journal response was incomplete.');
                return;
            }
            if (characterId === null) {
                addCharacterChoices(answer.body);
            }
            setStatus(count === 0 ? 'No recorded scenes for this selection.' : 'Showing ' + String(count) + ' past observation(s).');
        }).catch(function () {
            showFailure(null);
        });
    }

    loadButton.addEventListener('click', function () {
        if (filter.value === '') {
            loadJournal(null);
            return;
        }
        var characterId = Number(filter.value);
        if (!isCharacterId(characterId)) {
            setStatus('Choose a valid CHIM character ID.');
            return;
        }
        loadJournal(characterId);
    });

    filter.addEventListener('change', function () {
        requestSerial += 1;
        loadButton.disabled = false;
        clearChildren(list);
        summary.textContent = 'Choose Show journal to load this character.';
        setStatus('The displayed records are hidden until you load the selected scope.');
    });

    loadJournal(null);
}());
