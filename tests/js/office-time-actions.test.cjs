const {test} = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const source = fs.readFileSync(require('node:path').join(__dirname, '../../public/assets/js/office-time-actions.js'), 'utf8');

function setup(results) {
    const events = {};
    const frameEvents = {};
    const modalEvents = {};
    const childEvents = {};
    const rows = {};
    const footer = {};
    const count = {};
    const notice = {classList: {add() {}, remove() {}, replace() {}}};
    const table = {tBodies: [rows], setAttribute() {}, removeAttribute() {}, focus() {}};
    const title = {};
    const child = {querySelector: () => null, addEventListener: (event, handler) => {childEvents[event] = handler;}};
    const frame = {
        contentDocument: child,
        hasAttribute: key => Boolean(frame[key]),
        removeAttribute: key => {delete frame[key];},
        addEventListener: (event, handler) => {frameEvents[event] = handler;},
    };
    const modal = {
        dataset: {refreshFailed: 'Refresh the list.'},
        querySelector: selector => selector === '.modal-title' ? title : frame,
        addEventListener: (event, handler) => {modalEvents[event] = handler;},
    };
    const calls = {requests: [], history: [], updates: [], opens: 0, closes: 0};
    const window = {
        location: {href: 'https://hr.test/admin/office-times?branch_id%5B%5D=2&search=day&page=3', origin: 'https://hr.test'},
        history: {replaceState: (_, __, url) => calls.history.push(new URL(url))},
        bootstrap: {Modal: {getOrCreateInstance: () => ({show: () => calls.opens++, hide: () => calls.closes++})}},
    };
    const document = {
        getElementById: id => ({officeTimeActionModal: modal, officeTimeTable: table, officeTimePagination: footer, officeTimeActionNotice: notice})[id],
        querySelector: () => count,
        addEventListener: (event, handler) => {events[event] = handler;},
        dispatchEvent: event => calls.updates.push(event.type),
    };
    vm.runInNewContext(source, {
        window, document, URL,
        CustomEvent: class {constructor(type) {this.type = type;}},
        fetch: async (url, options) => {
            calls.requests.push({url: new URL(url), headers: options.headers});
            const result = results.shift();
            return {ok: Boolean(result), json: async () => result};
        },
    });
    const open = href => events.click({
        target: {closest: () => ({href: 'https://hr.test' + href, title: 'Office Time'})},
        preventDefault() {},
    });
    return {open, child, frame, frameEvents, modalEvents, childEvents, notice, calls, rows, footer, count};
}

test('a successful office time action refreshes results, preserving filters and moving off a deleted last page', async () => {
    const s = setup([
        {lastPage: 2},
        {lastPage: 2, rows: '<tbody>Updated rows</tbody>', pagination: '<div>Page 2</div>', count: '16'},
    ]);
    s.open('/admin/office-times/delete/1');
    assert.equal(new URL(s.frame.src).searchParams.get('office_time_modal'), '1');
    await s.frameEvents.load();
    s.child.querySelector = () => ({textContent: 'Deleted'});
    await s.frameEvents.load();

    assert.equal(s.calls.opens, 1);
    assert.equal(s.calls.closes, 1);
    assert.deepEqual(s.calls.requests.map(({url}) => url.searchParams.get('page')), ['3', '2']);
    for (const {url, headers} of s.calls.requests) {
        assert.equal(url.searchParams.get('branch_id[]'), '2');
        assert.equal(url.searchParams.get('search'), 'day');
        assert.equal(headers['X-Office-Time-Results'], '1');
    }
    assert.equal(s.calls.history[0].searchParams.get('page'), '2');
    assert.equal(s.rows.outerHTML, '<tbody>Updated rows</tbody>');
    assert.equal(s.footer.outerHTML, '<div>Page 2</div>');
    assert.equal(s.count.textContent, '16');
    assert.deepEqual(s.calls.updates, ['directory:updated']);
});

test('validation and cancellation keep the directory as it was', async () => {
    const s = setup([]);
    s.open('/admin/office-times/1/edit');
    await s.frameEvents.load();
    s.childEvents.submit({defaultPrevented: false});
    let prevented = false;
    s.modalEvents['hide.bs.modal']({preventDefault() {prevented = true;}});
    assert.equal(prevented, true);
    await s.frameEvents.load();
    assert.equal(s.calls.closes, 0);
    s.childEvents.click({target: {closest: () => true}, preventDefault() {}});
    assert.equal(s.calls.closes, 1);
    assert.equal(s.calls.requests.length, 0);
});
