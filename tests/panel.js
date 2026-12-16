const assert = require('node:assert/strict');
const {readFileSync} = require('node:fs');
const source = readFileSync(process.argv[2], 'utf8');

// Exercise only the timer and completion path, without evaluating Docker actions.
const start = source.indexOf('function dpsHiddenNativeTable() {');
const end = source.indexOf('  docker = [];', start);
const finish = source.match(/^    if \(!hiddenInitialLoad\).*\.hide\('slow'\);$/m);
assert.ok(start > 0 && end > start && finish);
const load = new Function('$', 'timers', 'setTimeout', 'document', `${source.slice(start, end)}
  return function() { ${finish[0]} };
}
return loadlist;`);

for (const [init, folders, native, slow, expected, layout] of [
  [true, true, false, true, []],
  [true, true, false, true, ['show','hide'], 'accordion'],
  [true, true, false, true, ['show','hide'], 'legacy buttons'],
  [true, true, false, true, ['show','hide'], 'missing buttons'],
  [true, true, false, true, ['show','hide'], 'unrelated hidden table'],
  [true, true, false, true, ['show','hide'], 'missing table'],
  [true, true, true, true, ['show','hide']],
  [true, false, true, true, ['show','hide']],
  [true, false, false, true, ['show','hide']],
  [undefined, true, false, true, ['show','hide']],
  [true, true, false, false, ['hide']],
]) {
  const events = [];
  let onDelay;
  const wrapper = {style:{display:layout === 'unrelated hidden table' ? '' : 'none'}};
  const table = {closest: selector => selector === 'details' ? layout === 'accordion' : wrapper};
  const document = {getElementById: () => layout === 'missing table' ? null : table};
  const $ = selector => ({
    is: state => {
      assert.equal(state, ':visible');
      return selector === table ? native : selector === '#docker-folders-frame' && folders;
    },
    css: key => {
      assert.equal(selector, '.js-actions');
      assert.equal(key, 'display');
      if (layout === 'missing buttons') return undefined;
      return layout === 'legacy buttons' ? 'block' : 'none';
    },
    show: () => events.push('show'),
    hide: () => events.push('hide'),
  });
  const done = load($, {}, callback => { onDelay = callback; }, document)(init);
  if (slow) onDelay();
  done();
  assert.deepEqual(events, expected);
}
console.log('Docker overlay visibility and reload paths passed');
