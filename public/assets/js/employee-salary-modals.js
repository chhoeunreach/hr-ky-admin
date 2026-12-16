(() => {
    const modal = document.getElementById('employeeSalaryClearModal');
    if (!modal) return;
    const form = modal.querySelector('[data-salary-delete-form]');
    const error = modal.querySelector('[data-salary-delete-error]');
    // The list is replaced on every refresh, so its checkboxes are read when needed.
    const boxes = () => Array.from(document.querySelectorAll('[data-salary-select]'));
    const updateSelection = () => {
        const all = boxes(), count = all.filter(box => box.checked).length;
        const button = document.querySelector('[data-salary-clear-selected]');
        const selectAll = document.getElementById('salarySelectAll');
        if (button) {
            button.disabled = count === 0;
            button.querySelector('[data-salary-selected-count]').textContent = count;
        }
        if (selectAll) {
            selectAll.checked = count > 0 && count === all.length;
            selectAll.indeterminate = count > 0 && count < all.length;
        }
    };
    document.addEventListener('change', event => {
        if (event.target.id === 'salarySelectAll') boxes().forEach(box => {box.checked = event.target.checked;});
        else if (!event.target.matches?.('[data-salary-select]')) return;
        updateSelection();
    });
    document.addEventListener('employee-salary:rendered', updateSelection);
    updateSelection();
    modal.addEventListener('show.bs.modal', event => {
        const employee = event.relatedTarget?.dataset || {};
        const ids = employee.employeeId ? [employee.employeeId] : boxes().filter(box => box.checked).map(box => box.value);
        form.reset();
        form.elements.employee_ids.value = ids.join(',');
        modal.querySelector('[data-salary-delete-employee]').textContent = employee.employeeName
            || modal.dataset.countLabel.replace('__COUNT__', ids.length);
        error.textContent = '';
    });
    form.addEventListener('submit', event => {
        event.preventDefault();
        error.textContent = '';
        form.dispatchEvent(new CustomEvent('employee-salary:submit', {bubbles: true, cancelable: true}));
    });
})();
