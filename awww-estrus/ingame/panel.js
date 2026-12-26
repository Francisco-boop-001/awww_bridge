'use strict';
(() => {
  const api = window.chimPlugin;
  const $ = id => document.getElementById(id);
  const fields = ['cries', 'reactions', 'chance', 'cooldown', 'aftermath', 'sample_seconds', 'promises'];
  const group = document.querySelector('fieldset');
  const tell = text => { $('feedback').textContent = text; };
  let initial, defaults;
  function values() {
    return Object.fromEntries(fields.map(id => [id, $(id).type === 'checkbox' ? $(id).checked : Number($(id).value)]));
  }
  function changes() {
    return Object.fromEntries(Object.entries(values()).filter(([k,v]) => initial[k] !== v));
  }
  function draw() {
    $('back').textContent = '‹ Plugins';
    const {reactions,chance,cooldown,aftermath,sample_seconds} = values();
    $('chance').disabled = $('cooldown').disabled = !reactions;
    for (const [id, label] of Object.entries({sample_seconds:sample_seconds+' s',chance:chance+'%',cooldown:cooldown+' s',aftermath:aftermath ? aftermath+' min' : 'Off'})) {
      document.querySelector('output[for="'+id+'"]').textContent = label;
      $(id).setAttribute('aria-valuetext',label);
    }
    $('apply').disabled = group.disabled || !Object.keys(changes()).length;
    $('defaults').disabled = group.disabled;
    $('forget').disabled = group.disabled;
    $('confirmForget').disabled = group.disabled;
    enableActions();
  }
  function fill(source) {
    for (const id of fields) {
      const el = $(id);
      if (el.type === 'checkbox') el.checked = source[id];
      else el.value = source[id];
    }
    draw();
  }
  function load(form) {
    const settings = Object.fromEntries((form?.sections || []).flatMap(group =>
      group.settings.map(s => [s.key,s])));
    if (fields.some(id => !settings[id])) {
      tell('Settings unavailable. Reopen this page when CHIM is connected.');
      return false;
    }
    initial = {};
    defaults = {};
    for (const id of fields) {
      const s = settings[id];
      initial[id] = s.value;
      defaults[id] = s.default;
      if ($(id).type === 'range') {
        $(id).min = s.min;
        $(id).max = s.max;
        $(id).step = s.step || 1;
      }
    }
    group.disabled = false;
    fill(initial);
    tell('');
    return true;
  }
  const actionButtons = document.querySelectorAll('[data-op]');
  function enableActions() {
    const follow = initial?.promises === true;
    for (const b of actionButtons) {
      const hasEdits = initial && Object.keys(changes()).length;
      b.disabled = group.disabled || !initial || !!hasEdits || (!follow && b.closest('#checkinActions') !== null);
    }
    $('checkinHint').textContent = follow ? 'Aim at your companion indoors. Stay close, in sight and out of danger.' : 'Enable follow-ups under On the road.';
  }
  function showActions(visible) {
    $('actionTab').setAttribute('aria-pressed',String(visible));
    $('settings').hidden = $('defaults').hidden = $('apply').hidden = visible;
    $('actions').hidden = !visible;
    if (visible) {
      $('fieldTab').setAttribute('aria-pressed','false');
      $('voiceTab').setAttribute('aria-pressed','false');
      tell(initial && Object.keys(changes()).length ? 'Apply your changes before using Actions.' : '');
      enableActions();
    }
  }
  $('actionTab').onclick = () => showActions(true);
  for (const b of actionButtons) b.onclick = async () => {
    if (b.disabled || group.disabled || !initial || Object.keys(changes()).length) return;
    group.disabled = $('back').disabled = true;
    draw();
    tell('Checking…');
    const op = b.dataset.op;
    try {
      const answer = body(await api.callRoute('POST','control',{body:{op}}));
      if (answer?.queued === 1) {
        tell('Request sent. Keep your aim steady.');
        api.close();
      } else if (answer?.queued === 0) {
        tell(op.startsWith('drill_') ? 'Practice unavailable. Agree on a lookout first.' : 'Action unavailable right now.');
      } else tell('Request unconfirmed. Check the game before trying again.');
    } catch { tell('Request unconfirmed. Check the game before trying again.'); }
    finally { group.disabled = $('back').disabled = false; draw(); }
  };
  function tab(field) {
    showActions(false);
    tell('');
    $('field').hidden = $('guide').hidden = !field;
    $('voice').hidden = $('speech').hidden = field;
    $('voiceTab').setAttribute('aria-pressed',String(!field));
    $('fieldTab').setAttribute('aria-pressed',String(field));
    $('verify').hidden = true;
    $('forget').hidden = false;
  }
  $('voiceTab').onclick = () => tab(false);
  $('fieldTab').onclick = () => tab(true);
  $('forget').onclick = () => {
    $('forget').hidden = true;
    $('verify').hidden = false;
    $('cancel').focus();
  };
  $('cancel').onclick = () => tab(true);
  function body(reply) {
    if (reply?.httpStatus !== 200 || reply.routeStatus !== 200) return null;
    return typeof reply.body === 'string' ? JSON.parse(reply.body) : reply.body;
  }
  $('confirmForget').onclick = async () => {
    group.disabled = $('back').disabled = true;
    draw();
    let cleared = false;
    try {
      const result = await api.callRoute('POST','forget',{body:{confirm:'forget'}});
      cleared = body(result)?.ok === 1;
    } catch { /* An unanswered request is not a confirmed change. */ }
    finally {
      group.disabled = $('back').disabled = false;
      tab(true);
      draw();
      tell(cleared ? 'Cues cleared.' : 'Could not confirm the change.');
    }
  };
  async function pacing() {
    $('pacing').textContent = 'CHIM shares the speaking limit across NPCs.';
    try {
      const limits = body(await api.callRoute('GET','pacing'));
      if (Number.isInteger(limits?.gap) && Number.isInteger(limits.cap))
        $('pacing').textContent = 'Shared limit · '+limits.gap+' s minimum gap, '+limits.cap+' spontaneous lines per 10 minutes. Try a direct question sooner.';
    } catch { /* No estimate without the host's current policy. */ }
  }
  async function refresh() {
    $('refresh').disabled = true;
    const unavailable = () => {
      $('delivery').textContent = '';
      $('phase').textContent = 'No game report';
      $('heard').textContent = $('pending').textContent = '—';
      $('outcome').textContent = 'Delivery status unavailable. Check the game connection.';
    };
    try {
      const reply = await api.callRoute('GET','status');
      const stats = typeof reply?.body === 'string' ? JSON.parse(reply.body) : reply?.body;
      const title = {idle:'No recent scene',active:'Scene in progress',ended:'Scene finished'}[stats?.phase];
      if (!title || reply.httpStatus !== 200 || reply.routeStatus !== 200 ||
          !Number.isInteger(stats.heard) || !Number.isInteger(stats.pending)) return unavailable();
      $('phase').textContent = title;
      $('delivery').textContent = ({
        offered:'Reaction offered to the game.',
        accepted:'CHIM accepted the turn. Delivery pending.',
        handoff:'CHIM handed off a line. Waiting for the game.',
        unknown:'No final delivery report arrived.'
      })[stats.delivery] || '';
      $('heard').textContent = stats.heard;
      $('pending').textContent = stats.pending;
      $('outcome').textContent = ({
        played:'The game delivered the last line as voice or text.',
        busy:'Dialogue was busy on the last attempt.',
        skipped:'CHIM skipped the last line.',
        expired:'The opportunity expired without confirmed delivery.',
        failed:'The game could not finish the last line.'
      })[stats.last] || (stats.phase === 'idle' ? 'Waiting for a verified scene.' : 'No delivery result yet.');
    } catch { unavailable(); }
    finally { await pacing(); $('refresh').disabled = false; }
  }
  $('refresh').onclick = refresh;
  $('preferences').oninput = () => { draw(); tell(''); };
  $('defaults').onclick = () => { fill(defaults); tell(''); };
  $('apply').onclick = async () => {
    const updates = changes();
    if (!Object.keys(updates).length) return;
    group.disabled = $('back').disabled = true;
    draw();
    tell('Saving…');
    try {
      const result = await api.saveSettings(updates);
      if (result?.outcome === 'saved') {
        if (!result.form || !load(result.form)) initial = {...initial,...updates};
        tell('Settings saved.');
      } else if (result?.outcome === 'refused') {
        tell('CHIM refused these values. Check the settings and try again.');
      } else {
        tell('Save unconfirmed. Check the server before trying again.');
      }
    } catch { tell('Save unconfirmed. Check your connection.'); }
    finally { group.disabled = $('back').disabled = false; draw(); }
  };
  $('back').onclick = () => {
    if (initial && Object.keys(changes()).length && $('back').textContent !== 'Discard changes') {
      $('back').textContent = 'Discard changes';
      tell('Apply your changes or discard them.');
    } else api.back();
  };
  if (api) {
    refresh();
    api.getSettings().then(load).catch(() => load(null));
  } else {
    load(null);
    $('refresh').disabled = $('back').disabled = true;
    $('outcome').textContent = 'Open this page in CHIM.';
  }
})();
