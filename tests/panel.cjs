'use strict';
// Use the actual tagged browser bridge in a sandboxed frame. No external site, game, model or server.
const {chromium} = require('playwright');
const fs = require('node:fs');
const assert = require('node:assert/strict');
const path = require('node:path');
const root = path.resolve(__dirname, '..');
const project = path.join(root,'awww-estrus');
const source = process.argv[2];
const out = path.join(root,'artifacts','panel');
fs.mkdirSync(out,{recursive:true});
const manifest = JSON.parse(fs.readFileSync(path.join(project,'plugin.json')));
const base = '/Data/CHIM/Plugins/awww-estrus/';
const host = '<!doctype html><style>*{border:0;margin:0}iframe{display:block;width:100vw;height:100vh}</style>' +
  '<iframe sandbox="allow-scripts" src="' + base + 'ingame/index.html"></iframe>' +
  '<script>window.settings = ' + JSON.stringify(manifest.settings) + ';' +
  '(' + function () {
    let values = Object.fromEntries(Object.entries(settings).map(([k,s])=>[k,s.default]));
    window.calls = [];
    const form = () => ({plugin:{id:'awww-estrus'},sections:[{title:'Voice',settings:
      Object.keys(settings).map(key=>({...settings[key],key,value:values[key]}))}],connectors:{}});
    window.addEventListener('message', event => {
      const msg = event.data;
      if (msg.chimPlugin !== 1 || !msg.id) return;
      window.calls.push(msg);
      let answer = null;
      if (msg.type === 'getSettings' && !window.offline) answer = form();
      if (msg.type === 'callRoute' && !window.offline) {
        answer = {httpStatus:200,routeStatus:200,body: msg.path==='control'? {queued:window.acceptControl?1:0} : msg.path==='pacing'? {gap:30,cap:3} : msg.path==='forget'? {ok:1} :
          {phase:'active',heard:2,pending:1,last:'busy',delivery:'handoff'}};
      }
      if (msg.type === 'saveSettings') {
        if (window.reject) answer = {outcome:'refused',fields:{chance:'Rejected.'}};
        else {
          values = {...values,...msg.values};
          answer={outcome:'saved',form:form()};
        }
      }
      event.source.postMessage({chimPlugin:1,reply:msg.id,answer}, '*');
    });
  }.toString() + ')()</script>';
async function run() {
  assert.ok(fs.existsSync(path.join(project,'ingame','index.html')), 'Missing native plugin page');
  const browser = await chromium.launch({headless:true, executablePath:process.env.CHIM_TEST_BROWSER, args:['--disable-background-networking']});
  try {
    const page = await browser.newPage({viewport:{width:1040,height:620}});
    page.setDefaultTimeout(3500);
    const errors = [];
    page.on('pageerror',err=>errors.push(err.message));
    await page.route('**/*',route=>{
      const url = new URL(route.request().url());
      if (url.hostname !== 'fixture.invalid') throw Error('Unexpected external request');
      if (url.pathname === '/') return route.fulfill({contentType:'text/html',body:host});
      if (url.pathname === '/Data/PrismaUI/views/CHIM/plugin_bridge.js')
        return route.fulfill({path:path.join(source,'client',url.pathname.slice(1))});
      if (url.pathname.startsWith(base+'ingame/'))
        return route.fulfill({path:path.join(project,url.pathname.slice(base.length))});
      return route.abort();
    });
    page.setDefaultTimeout(5500);
    await page.goto('https://fixture.invalid/');
    const f = page.frameLocator('iframe');
    await f.locator('#chance:enabled').waitFor();
    assert.equal(await f.locator('#heard').textContent(),'2');
    assert.match(await f.locator('dl').textContent(),/delivered/i);
    assert.match(await f.locator('.note').textContent(),/text/i);
    assert.equal(await f.locator('#pending').textContent(),'1');
    assert.match(await f.locator('#outcome').textContent(),/busy|quiet|floor/i);
    const calls = await page.evaluate(()=>window.calls);
    assert.equal(calls.filter(m=>m.type==='callRoute'&&m.path==='status'&&m.method==='GET').length,1);
    for (const [width,height] of [[1040,620],[680,465],[390,844]]) {
      await page.setViewportSize({width,height});
      assert.ok(await f.locator('body').evaluate(el=>el.scrollWidth <= window.innerWidth));
      await page.screenshot({path:path.join(out,'window-'+width+'.png')});
      await f.locator('#apply').scrollIntoViewIfNeeded();
      await page.screenshot({path:path.join(out,'footer-'+width+'.png')});
      await f.locator('body').evaluate(()=>window.scrollTo(0,0));
    }
    assert.match(await f.locator('#pacing').textContent(), /30.*3/);
    assert.match(await f.locator('#delivery').textContent(), /handed|sent/i);
    await f.locator('#fieldTab').click();
    assert.equal(await f.locator('#promises').isChecked(),false);
    assert.equal(await f.locator('#sample_seconds').inputValue(),'3');
    for (const [width,height] of [[1040,620],[680,465],[390,844]]) {
      await page.setViewportSize({width,height});
      assert.ok(await f.locator('body').evaluate(el=>el.scrollWidth <= window.innerWidth));
      await page.screenshot({path:path.join(out,'field-'+width+'.png')});
    }
    await f.locator('#actionTab').click();
    assert.equal(await f.locator('[data-op="task"]').isDisabled(),true);
    await f.locator('#fieldTab').click();
    await f.locator('#sample_seconds').press('ArrowRight');
    await f.locator('#actionTab').click();
    assert.equal(await f.locator('[data-op="give_space"]').isDisabled(),true);
    await f.locator('#fieldTab').click();
    await f.locator('#promises').click();
    await f.locator('#apply').click();
    await f.locator('#feedback').getByText(/Settings saved/).waitFor();
    await f.locator('#apply:disabled').waitFor();
    assert.deepEqual((await page.evaluate(()=>calls.filter(c=>c.type==='saveSettings').at(-1).values)),{sample_seconds:4,promises:true});
    await f.locator('#actionTab').click();
    for (const [width,height] of [[1040,620],[680,465],[390,844]]) {
      await page.setViewportSize({width,height});
      assert.ok(await f.locator('body').evaluate(el=>el.scrollWidth <= window.innerWidth));
      await page.mouse.move(0,0);
      assert.equal(await f.locator('nav [aria-pressed="true"]').count(),1);
      await page.screenshot({path:path.join(out,'actions-'+width+'.png')});
    }
    assert.equal(await f.locator('[data-op]').count(),9);
    await f.locator('[data-op="keep_watch"]').click();
    await f.locator('#feedback').getByText(/unavailable/i).waitFor();
    const command=await page.evaluate(()=>calls.filter(c=>c.path==='control').at(-1));
    assert.deepEqual(command.body,{op:'keep_watch'});
    assert.equal(command.method,'POST');
    await page.evaluate(()=>window.acceptControl=true);
    await f.locator('[data-op="drill_mark"]').click();
    await page.waitForFunction(()=>calls.some(c=>c.type==='close'));
    await f.locator('#fieldTab').click();
    await f.locator('#forget').click();
    assert.equal((await page.evaluate(()=>calls.filter(c=>c.path==='forget').length)),0);
    await f.locator('#confirmForget').click();
    await f.locator('#feedback').getByText(/cleared/i).waitFor();
    const erasures=await page.evaluate(()=>calls.filter(c=>c.path==='forget'));
    assert.equal(erasures.length,1);
    assert.deepEqual(erasures[0].body,{confirm:'forget'});
    await f.locator('#voiceTab').click();
    await f.locator('#chance').press('ArrowRight');
    await f.locator('#apply').click();
    await f.locator('#feedback').getByText(/Settings saved/).waitFor();
    await f.locator('#apply:disabled').waitFor();
    assert.deepEqual((await page.evaluate(()=>calls.filter(c=>c.type==='saveSettings').at(-1).values)),{chance:61});
    await f.locator('#reactions').click();
    assert.equal(await f.locator('#cooldown').isDisabled(),true);
    assert.equal(await f.locator('#cries').isChecked(),true);
    await page.evaluate(()=>window.reject=true);
    await f.locator('#apply').click();
    await f.locator('#apply:enabled').waitFor();
    assert.equal(await f.locator('#reactions').isChecked(),false);
    await f.locator('#defaults').click();
    assert.equal(await f.locator('#reactions').isChecked(),true);
    assert.equal(await f.locator('#chance').inputValue(),'60');
    await page.evaluate(()=>window.offline=true);
    await f.locator('#refresh').click();
    await f.locator('#outcome').getByText(/unavailable|connection/i).waitFor();
    assert.equal(await f.locator('#chance').inputValue(),'60');
    assert.equal(await f.locator('#heard').textContent(),'—');
    assert.deepEqual(errors,[]);
    console.log('PASS: actual CHIM bridge, 3 frame sizes, seven settings, nine direct control choices, three pages, shared limits, confirmation before forget, changed-only save, refusal, reset and offline status.');
  } finally {await browser.close();}
}
run().catch(e=>{console.error(e);process.exitCode=1;});
