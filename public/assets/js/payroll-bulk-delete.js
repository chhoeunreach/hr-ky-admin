function initPayrollBulkDelete(text) {
    const form = document.getElementById('payrollBulkDelete');
    const selectAll = document.getElementById('payrollSelectAll');
    if (!form || !selectAll) return;

    const boxes = Array.from(document.querySelectorAll('.payroll-select'));
    const selected = () => boxes.filter(box => box.checked);
    const refresh = () => {
        const count = selected().length;
        form.querySelector('[data-selected-count]').textContent = count;
        form.querySelector('[type="submit"]').disabled = count === 0;
        selectAll.disabled = boxes.length === 0;
        selectAll.checked = boxes.length > 0 && count === boxes.length;
        selectAll.indeterminate = count > 0 && count < boxes.length;
    };

    selectAll.addEventListener('change', () => {
        const checked = selectAll.checked;
        boxes.forEach(box => { box.checked = checked; });
        refresh();
    });
    boxes.forEach(box => box.addEventListener('change', refresh));
    form.addEventListener('submit', event => {
        event.preventDefault();
        const ids = selected().map(box => box.value);
        if (!ids.length) return;
        Swal.fire({
            title: text.title.replace(':count', ids.length),
            showDenyButton: true,
            confirmButtonText: text.yes,
            denyButtonText: text.no,
            padding: '10px 50px 10px 50px',
            allowOutsideClick: false,
        }).then(result => {
            if (!result.isConfirmed) return;
            form.elements.payslip_ids.value = ids.join(',');
            form.querySelector('[type="submit"]').disabled = true;
            form.submit();
        });
    });
    refresh();
}
