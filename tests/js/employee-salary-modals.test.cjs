const {test} = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const source = fs.readFileSync(path.join(__dirname, '../../public/assets/js/employee-salary-modals.js'), 'utf8');
function setup() {
    const handlers = {}, changes = {}, dispatched = [];
    const error = {textContent: 'Previous error'}, employee = {}, count = {};
    const boxes = ['20', '21', '22'].map(value => ({value, checked: false, matches: () => true}));
    const selectAll = {id: 'salarySelectAll', checked: false}, button = {querySelector: () => count};
    const form = {elements: {employee_ids: {}}, resets: 0, reset() {this.resets++;},
        addEventListener(type, handler) {handlers[type] = handler;}, dispatchEvent(event) {dispatched.push(event);}};
    const modal = {dataset: {countLabel: 'Selected: __COUNT__'},
        querySelector: selector => selector.includes('error') ? error : selector.includes('employee]') ? employee : form,
        addEventListener(type, handler) {handlers[type] = handler;}};
    vm.runInNewContext(source, {document: {getElementById: id => id === 'salarySelectAll' ? selectAll : modal,
        querySelector: () => button, querySelectorAll: () => boxes, addEventListener(type, handler) {changes[type] = handler;}},
        CustomEvent: class {constructor(type, options) {this.type = type; Object.assign(this, options);}}});
    const toggle = (box, checked) => {box.checked = checked; changes.change({target: box});};
    return {handlers, dispatched, form, error, employee, boxes, selectAll, button, count, toggle};
}
test('the row menu targets only that employee, whatever is selected', () => {
    const state = setup();
    state.toggle(state.boxes[0], true);
    state.handlers['show.bs.modal']({relatedTarget: {dataset: {employeeId: '22', employeeName: 'Employee 22'}}});
    assert.equal(state.form.elements.employee_ids.value, '22');
    assert.equal(state.employee.textContent, 'Employee 22');
    assert.equal(state.error.textContent, '');
    assert.equal(state.form.resets, 1);
});
test('the toolbar button clears the selected employees', () => {
    const state = setup();
    assert.equal(state.button.disabled, true);
    state.toggle(state.boxes[0], true); state.toggle(state.boxes[2], true);
    assert.deepEqual([state.button.disabled, state.count.textContent, state.selectAll.indeterminate], [false, 2, true]);
    state.handlers['show.bs.modal']({relatedTarget: {dataset: {}}});
    assert.equal(state.form.elements.employee_ids.value, '20,22');
    assert.equal(state.employee.textContent, 'Selected: 2');
    state.toggle(state.selectAll, true);
    assert.equal(state.count.textContent, 3);
});
test('the form submits through the section refresh handler instead of navigating', () => {
    const state = setup(); let prevented = false;
    state.handlers.submit({preventDefault() {prevented = true;}});
    assert.equal(prevented, true);
    assert.equal(state.dispatched[0].type, 'employee-salary:submit');
    assert.equal(state.dispatched[0].cancelable, true);
});
