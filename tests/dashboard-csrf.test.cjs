const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');
const vm = require('node:vm');

for (const filename of ['src/Dashboard.js', 'Dashboard.js']) {
  test(`${filename}: reload sends the wrapper's CSRF token, not body attributes`, () => {
    const body = {};
    const wrapper = { 'data-csrf-name': 'TOKEN123', 'data-csrf-value': '001234' };
    const panel = { length: 1, data: key => ({ key: 0, panel: 'collection' })[key] };
    const document = { location: { pathname: '/admin/dashboard/', search: '?test=1' } };
    const requests = [];
    let reload;

    const $ = selector => {
      if (typeof selector === 'function') return selector();
      if (selector === panel) return panel;
      if (selector === document) {
        return {
          on: (event, selector, handler) => { if (event === 'reload') reload = handler; },
          trigger: () => {},
        };
      }
      const elements = selector === '.Dashboard' ? [body, wrapper]
        : selector === '.Dashboard[data-csrf-name]' ? [wrapper] : [];
      return {
        // jQuery's attr getter reads only the first matched element.
        attr: key => elements[0]?.[key],
        each: () => {},
      };
    };
    $.post = (url, data) => {
      requests.push({ url, data });
      return { done: () => ({ fail: () => {} }) };
    };

    const source = fs.readFileSync(path.join(__dirname, '..', filename), 'utf8')
      .replace("import setupTooltips from './lib/tooltips';", '');
    vm.runInNewContext(source, { $, document, console });

    for (const params of [{ 'actions[trash][1234]': 1 }, { 'actions[publish][1234]': '' }, { page: 2 }, {}]) {
      reload({ target: panel }, { params });
      const request = requests.at(-1);
      assert.equal(request.url, '/admin/dashboard/?test=1');
      assert.equal(request.data.TOKEN123, '001234');
      assert.equal(request.data.dashboard, 1);
      assert.equal(request.data.key, 0);
      assert.equal(request.data.panel, 'collection');
      for (const [key, value] of Object.entries(params)) assert.equal(request.data[key], value);
    }
    assert.equal(requests.length, 4);
  });
}
