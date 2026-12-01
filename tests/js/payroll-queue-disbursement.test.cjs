const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');
const vm = require('node:vm');

const viewPath = path.join(__dirname, '../../resources/views/admin/payroll-queue');
const page = fs.readFileSync(path.join(viewPath, 'index.blade.php'), 'utf8');
const modal = fs.readFileSync(path.join(viewPath, 'partials/disburse-modal.blade.php'), 'utf8');
const feather = require('../../public/assets/vendors/feather-icons/feather.js');
const modalScript = page.slice(
    page.indexOf('    const payrollFields ='),
    page.indexOf('    // Submit Disbursement'),
).replace(/@js\(__\('([^']+)'\)\)/g, (_, key) => JSON.stringify(key));

function setup(...responses) {
    const elements = new Map(Array.from(modal.matchAll(/id="([^"]+)"/g), ([, id]) => [
        id, {
            style: {}, dataset: {}, options: [], validity: {valid: true}, disabled: true, handlers: {},
            addEventListener(event, handler) { this.handlers[event] = handler; },
            reportValidity() { return this.validity.valid && this.value !== ''; },
            blur() { this.lastCommit = this.handlers.change(); },
            appendChild(option) { this.options.push(option); },
        },
    ]));
    const fields = Array.from(modal.matchAll(/id="([^"]+)" data-payroll-group="([^"]+)" data-payroll-field="([^"]+)" data-payroll-display="([^"]+)"/g),
        ([, id, payrollGroup, payrollField, payrollDisplay]) => {
            const input = elements.get(id);
            input.dataset = {payrollGroup, payrollField, payrollDisplay};
            return input;
        });
    const requests = [];
    const alerts = [];
    const model = {visible: false, show() { this.visible = true; }, hide() { this.visible = false; }};
    const context = vm.createContext({
        document: {getElementById: id => elements.get(id), createElement: () => ({})},
        disburseModalEl: {querySelectorAll: () => fields},
        alert: message => alerts.push(message),
        fetch: async (url, options) => {
            requests.push({url, options});
            assert.equal(options.headers.Accept, 'application/json');
            return responses.shift();
        },
        paymentUrl: (action, ticketId) => `/hrs/admin/payroll-queue/ticket/${ticketId}/${action}`,
        disburseModal: model,
        loadingSpinner: elements.get('modalLoadingSpinner'),
        contentContainer: elements.get('modalContentContainer'),
        btnConfirm: elements.get('btnConfirmDisburse'),
    });
    vm.runInContext(modalScript, context);
    return {open: () => context.openDisburseModal(42), elements, alerts, model, requests};
}

test('payroll queue page uses icons supported by its bundled Feather library', () => {
    for (const view of [page, modal]) {
        for (const [, name] of view.matchAll(/data-feather="([^"]+)"/g)) {
            assert.equal(typeof feather.icons[name]?.toSvg, 'function', name);
        }
    }
});

test('opening a valid payroll ticket leaves the details visible and payment enabled', async () => {
    const dialog = setup({
        ok: true,
        json: async () => ({
            success: true,
            data: {
                employee: {name: 'Employee'},
                ticket: {ticket_number: 'A-001', session: {month: '2026-11'}},
                payslip: {bonus: 0},
                deductions: {},
                earnings: {},
                net_salary: 125,
                payment_methods: [{id: 2, name: 'Cash'}],
            },
        }),
    });
    await dialog.open();
    assert.deepEqual(dialog.alerts, []);
    assert.equal(dialog.model.visible, true);
    assert.equal(dialog.elements.get('modalNetSalaryDisplay').textContent, '$125.00');
    assert.equal(dialog.elements.get('modalContentContainer').style.display, 'block');
    assert.equal(dialog.elements.get('btnConfirmDisburse').disabled, false);
});

test('a ticket without a payslip opens for manual review with payment disabled', async () => {
    const dialog = setup({
        ok: true,
        json: async () => ({
            success: true,
            data: {
                employee: {name: 'Employee'},
                ticket: {ticket_number: 'A-001'},
                payslip: null,
                manual_entry: true,
                can_quick_update: true,
                can_disburse: false,
                deductions: {leave: 0},
                earnings: {basic_salary: 0},
                net_salary: 0,
                payment_methods: [{id: 2, name: 'Cash'}],
            },
        }),
    });
    await dialog.open();
    assert.equal(dialog.model.visible, true);
    assert.equal(dialog.elements.get('modalEarnBasicInput').disabled, false);
    assert.equal(dialog.elements.get('btnConfirmDisburse').disabled, true);
    assert.match(dialog.elements.get('modalPayrollEditNote').textContent, /manual_entry_note/);
});

test('an expired session shows the sign-in message and keeps payment disabled', async () => {
    const dialog = setup({redirected: true, json: async () => assert.fail('Login HTML is not payroll JSON')});
    await dialog.open();
    assert.match(dialog.alerts[0], /សូមចូលគណនីម្តងទៀត/);
    assert.equal(dialog.model.visible, false);
    assert.equal(dialog.elements.get('btnConfirmDisburse').disabled, true);
});

test('a rejected ticket shows the reason returned by Laravel', async () => {
    const message = 'This ticket is no longer active at a payroll counter.';
    const dialog = setup({ok: false, status: 400, json: async () => ({success: false, message})});
    await dialog.open();
    assert.deepEqual(dialog.alerts, [message]);
    assert.equal(dialog.model.visible, false);
    assert.equal(dialog.elements.get('btnConfirmDisburse').disabled, true);
});

test('quick edits autosave on field change or Enter and keep payment details', async () => {
    const original = {
        employee: {name: 'Employee'},
        ticket: {ticket_number: 'A-001'},
        deductions: {leave: 5, salary_advance: 1.25, total: 6.25},
        earnings: {sell: 10, gross_total: 130},
        net_salary: 125,
        revision: 'before',
        can_quick_update: true,
        has_saved_monthly_report: true,
        locked_fields: ['salary_advance'],
        payment_methods: [{id: 2, name: 'Cash'}, {id: 3, name: 'Bank'}],
    };
    const afterLeave = {
        ...original,
        deductions: {leave: 3, salary_advance: 1.25, total: 4.25},
        net_salary: 127,
        revision: 'after-leave',
    };
    const updated = {
        ...afterLeave,
        deductions: {leave: 3, salary_advance: 1.25, total: 4.25},
        earnings: {sell: 12, gross_total: 132},
        net_salary: 129,
        revision: 'after',
    };
    const wrap = data => {
        for (const [, group, field] of modal.matchAll(/data-payroll-group="([^"]+)" data-payroll-field="([^"]+)"/g)) {
            data[group][field] ??= 0;
        }
        return {ok: true, json: async () => ({success: true, data})};
    };
    const failed = {ok: false, json: async () => ({success: false, message: 'Save failed'})};
    const dialog = setup(wrap(original), wrap(afterLeave), failed, wrap(updated), wrap(updated));
    await dialog.open();
    assert.match(dialog.elements.get('modalPayrollEditNote').textContent, /saved_report_edit_note/);
    const leave = dialog.elements.get('modalDedLeaveInput');
    const sell = dialog.elements.get('modalEarnSellInput');
    const payment = dialog.elements.get('modalPaymentMethod');
    const save = dialog.elements.get('btnSavePayrollChanges');
    const confirm = dialog.elements.get('btnConfirmDisburse');
    payment.value = '3';
    leave.value = '';
    leave.handlers.input();
    await leave.handlers.change();
    assert.equal(dialog.requests.length, 1);
    assert.equal(dialog.elements.get('modalTotalDeductions').textContent, '-$6.25');
    assert.equal(confirm.disabled, true);

    leave.value = '3';
    leave.handlers.input();
    assert.equal(dialog.requests.length, 1);
    assert.equal(dialog.elements.get('modalTotalDeductions').textContent, '-$4.25');
    assert.equal(dialog.elements.get('modalTotalDeductionBadge').textContent, '-$4.25');
    const autosave = leave.handlers.change();
    assert.equal(confirm.disabled, true);
    assert.equal(save.hidden, true);
    await autosave;
    assert.equal(dialog.requests[1].url, '/hrs/admin/payroll-queue/ticket/42/update');
    assert.deepEqual(JSON.parse(dialog.requests[1].options.body), {
        amounts: {leave: '3'}, expected_revision: 'before',
    });
    assert.equal(dialog.elements.get('modalNetSalaryDisplay').textContent, '$127.00');
    assert.equal(confirm.disabled, false);

    sell.value = '12';
    sell.handlers.input();
    let prevented = false;
    sell.handlers.keydown({key: 'Enter', preventDefault() { prevented = true; }});
    assert.equal(prevented, true);
    await sell.lastCommit;
    assert.deepEqual(JSON.parse(dialog.requests[2].options.body), {
        amounts: {sell: '12'}, expected_revision: 'after-leave',
    });
    assert.equal(confirm.disabled, true);
    assert.equal(save.hidden, false);
    assert.equal(sell.value, '12');
    await save.handlers.click();
    assert.equal(save.hidden, true);
    assert.equal(dialog.elements.get('modalNetSalaryDisplay').textContent, '$129.00');
    assert.equal(dialog.elements.get('modalTotalDeductions').textContent, '-$4.25');
    assert.equal(dialog.elements.get('modalTotalEarnings').textContent, '+$132.00');
    assert.equal(payment.value, '3');
    assert.equal(confirm.disabled, false);
    await dialog.elements.get('btnRefreshPayroll').handlers.click();
    assert.equal(payment.value, '3');
    assert.equal(dialog.model.visible, true);
});
