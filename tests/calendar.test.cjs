const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { join } = require('node:path');
const { test } = require('node:test');
const vm = require('node:vm');

const source = readFileSync(join(__dirname, '../src/components/blocks/calendar.vue'), 'utf8');
const script = source.match(/<script>([\s\S]*?)<\/script>/)[1];

async function openEvent(status, data) {
  const navigations = [];
  const context = {
    module: { exports: {} },
    window: { location: { pathname: '/panel/pages/spielplan', assign: url => navigations.push(url) } },
    fetch: async () => ({ status, ok: status === 200, json: async () => data }),
    console: { error() {} },
  };
  vm.runInNewContext(script.replace('export default', 'module.exports ='), context);
  const component = context.module.exports;
  const state = component.data();
  state.info = 'Previous info';
  await component.methods.openEvent.call(state, { id: '123', date: '2026-11-25', title: 'Die Möwe' });
  return { state, navigations };
}

test('missing arrangement shows info instead of an error and releases loading state', async () => {
  const { state, navigations } = await openEvent(404, { code: 'arrangement_required' });
  assert.equal(state.info, 'Das Arrangement »Die Möwe« muss zuerst unter »Arrangements« angelegt und mit Eventim verknüpft werden.');
  assert.equal(state.error, null);
  assert.equal(state.openingEvent, null);
  assert.deepEqual(navigations, []);
});

test('missing event date retains the lookup error and clears previous info', async () => {
  const { state } = await openEvent(404, { code: 'event_not_found' });
  assert.equal(state.error, 'Für diesen Termin wurde keine Event-Seite gefunden.');
  assert.equal(state.info, null);
});

test('linked events still navigate to their Panel page and clear previous info', async () => {
  const { state, navigations } = await openEvent(200, { url: '/panel/pages/spielplan+arrangement+123-20261125' });
  assert.equal(state.info, null);
  assert.equal(state.error, null);
  assert.deepEqual(navigations, ['/panel/pages/spielplan+arrangement+123-20261125']);
});
