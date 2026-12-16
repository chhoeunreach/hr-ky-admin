const {test} = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');
const source = fs.readFileSync(path.join(__dirname, '../../public/assets/js/payroll-bulk-delete.js'), 'utf8');

function setup(confirmed, ids = ['1', '2', '3']) {
    const element = values => Object.assign({handlers: {}, addEventListener(type, handler) {this.handlers[type] = handler;}}, values);
    const boxes = ids.map(value => element({value, checked: false}));
    const count = {}, button = {}, dialogs = [];
    const selectAll = element({checked: false});
    const form = element({elements: {payslip_ids: {}}, submitted: false, submit() {this.submitted = true;},
        querySelector: selector => selector === '[data-selected-count]' ? count : button});
    const context = {
        document: {getElementById: id => id === 'payrollBulkDelete' ? form : selectAll, querySelectorAll: () => boxes},
        Swal: {fire(options) {dialogs.push(options.title); return Promise.resolve({isConfirmed: confirmed});}},
    };
    vm.runInNewContext(source + ";initPayrollBulkDelete({title: 'Delete :count?', yes: 'Yes', no: 'No'});", context);
    const toggle = (box, checked) => {box.checked = checked; box.handlers.change();};
    const submit = async () => {form.handlers.submit({preventDefault() {}}); await new Promise(setImmediate);};
    return {boxes, count, button, selectAll, form, dialogs, toggle, submit};
}

test('the button follows the selection and select all', () => {
    const page = setup(true);
    assert.equal(page.button.disabled, true);
    page.toggle(page.boxes[0], true);
    assert.deepEqual([page.count.textContent, page.button.disabled, page.selectAll.indeterminate], [1, false, true]);
    page.toggle(page.selectAll, true);
    assert.deepEqual([page.count.textContent, page.selectAll.checked], [3, true]);
    page.toggle(page.selectAll, false);
    assert.deepEqual([page.count.textContent, page.button.disabled], [0, true]);
    assert.equal(setup(true, []).selectAll.disabled, true);
});

test('only selected payslips are submitted, after confirmation', async () => {
    const page = setup(true);
    page.toggle(page.boxes[0], true); page.toggle(page.boxes[2], true);
    await page.submit();
    assert.deepEqual(page.dialogs, ['Delete 2?']);
    assert.deepEqual([page.form.elements.payslip_ids.value, page.form.submitted], ['1,3', true]);
    const declined = setup(false);
    declined.toggle(declined.boxes[0], true);
    await declined.submit();
    assert.equal(declined.form.submitted, false);
});
