(() => {
    const modal = document.getElementById('salaryIncreaseImportModal');
    if (!modal) return;

    const form = modal.querySelector('[data-salary-increase-import-form]');
    if (!form) return;
    const error = modal.querySelector('[data-salary-increase-import-error]');
    const success = modal.querySelector('[data-salary-increase-import-success]');
    const submit = modal.querySelector('[data-salary-increase-import-submit]');

    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (submit.disabled) return;
        error.hidden = true;
        success.hidden = true;
        submit.disabled = true;

        try {
            const response = await fetch(form.action, {
                method: 'POST',
                body: new FormData(form),
                credentials: 'same-origin',
                headers: {Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest'},
            });
            const result = await response.json();
            if (!response.ok) {
                const validationMessage = Object.values(result.errors || {}).flat()[0];
                throw new Error(validationMessage || result.message || 'Import failed.');
            }

            success.textContent = result.message;
            success.hidden = false;
            form.reset();
            document.dispatchEvent(new CustomEvent('employee-salary:changed'));
        } catch (failure) {
            error.textContent = failure.message || 'Import failed.';
            error.hidden = false;
        } finally {
            submit.disabled = false;
        }
    });

    modal.addEventListener('hidden.bs.modal', () => {
        form.reset();
        error.hidden = true;
        success.hidden = true;
    });
})();
