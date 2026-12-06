(() => {
    const dialog = document.getElementById('audience-dialog');
    if (!dialog) return;

    const launcher = document.getElementById('open-audience-dialog');
    const pickers = [...dialog.querySelectorAll('[data-audience-picker]')];
    const employeePicker = dialog.querySelector('[data-field="employee_ids"]');
    const employeeDropdown = document.getElementById('employee-dropdown');
    const employeeSearch = document.getElementById('employee-search');
    const employeeOptions = document.getElementById('employee-options');
    const employeeStatus = document.getElementById('employee-search-status');
    const selectedEmployees = document.getElementById('selected-employees');
    const showMore = document.getElementById('employee-more');
    const birthdayMode = document.getElementById('birthday_mode');
    const birthdayCompany = document.getElementById('birthday_company_id');
    const selectedInputs = picker => [...picker.querySelectorAll('[data-audience-value]:is(:checked, [type="hidden"])')];
    const optionName = input => input.dataset.label ?? input.closest('[data-audience-option]').dataset.label;
    const clearInput = input => {
        if (input.type === 'hidden') input.remove();
        else input.checked = false;
    };
    const selectedChips = picker => {
        const chips = new Map();
        for (const input of selectedInputs(picker)) {
            const name = optionName(input);
            const key = input.dataset.field === 'department_ids' ? 'saved:' + name : input.value;
            if (!chips.has(key)) chips.set(key, {name, inputs: []});
            chips.get(key).inputs.push(input);
        }
        return [...chips.values()];
    };

    let page = 0;
    let searchTimer;
    let pendingSearch;

    function renderPreview() {
        const filters = pickers.map(picker => {
            const names = selectedChips(picker).map(chip => chip.name);
            if (!names.length) return '';
            const summary = names.slice(0, 2).join(', ');
            const remaining = names.length > 2 ? ` +${names.length - 2}` : '';
            return `${picker.dataset.group}: ${summary}${remaining}`;
        }).filter(Boolean);
        const summary = filters.join(' · ') || 'All eligible employees';
        document.getElementById('audience-preview').textContent = summary;
        document.getElementById('audience-launcher-summary').textContent = summary;
    }

    function renderPicker(picker) {
        const isEmployeePicker = picker === employeePicker;
        const chosen = selectedInputs(picker);
        const selected = selectedChips(picker);
        picker.querySelector('[data-audience-count]').textContent = selected.length
            ? `${selected.length} selected`
            : (isEmployeePicker ? 'All matching' : 'All');
        const chips = picker.querySelector('[data-audience-chips]');
        chips.replaceChildren();
        for (const {name, inputs} of selected) {
            const chip = document.createElement('span');
            chip.className = 'fv-audience-chip';
            const text = document.createElement('span');
            text.textContent = name;
            const remove = document.createElement('button');
            remove.type = 'button';
            remove.textContent = '×';
            remove.setAttribute('aria-label', `Remove ${name}`);
            remove.addEventListener('click', () => {
                inputs.forEach(clearInput);
                updatePicker(picker);
                (chips.querySelector('button') || picker.querySelector('summary')).focus();
            });
            chip.append(text, remove);
            chips.append(chip);
        }
        if (isEmployeePicker) {
            const selected = new Set(chosen.map(input => input.value));
            employeeOptions.querySelectorAll('input').forEach(input => { input.checked = selected.has(input.value); });
        }
    }

    function updatePicker(picker) {
        renderPicker(picker);
        renderPreview();
        if (picker !== employeePicker) resetEmployeeSearch();
    }

    for (const picker of pickers) {
        const search = picker.querySelector('[data-audience-search]');
        search.addEventListener('keydown', event => {
            if (event.key === 'Enter') {
                event.preventDefault();
                if (picker === employeePicker) resetEmployeeSearch();
            }
        });
        picker.querySelector('[data-clear-audience]').addEventListener('click', () => {
            selectedInputs(picker).forEach(clearInput);
            updatePicker(picker);
        });
        if (picker !== employeePicker) {
            const options = [...picker.querySelectorAll('[data-audience-option]')];
            const selectVisible = picker.querySelector('[data-select-visible]');
            search.addEventListener('input', () => {
                const term = search.value.trim().toLocaleLowerCase();
                for (const option of options) {
                    option.hidden = !option.dataset.label.toLocaleLowerCase().includes(term);
                }
                const hasMatches = options.some(option => !option.hidden);
                picker.querySelector('[data-no-options]').hidden = hasMatches;
                selectVisible.disabled = !hasMatches;
            });
            picker.addEventListener('change', event => {
                if (event.target.matches('[data-audience-value]')) updatePicker(picker);
            });
            selectVisible.addEventListener('click', () => {
                for (const option of options.filter(option => !option.hidden)) {
                    option.querySelector('input').checked = true;
                }
                updatePicker(picker);
            });
        }
        renderPicker(picker);
    }
    renderPreview();

    function appendEmployeeOption(employee) {
        const label = document.createElement('label');
        label.className = 'fv-audience-option';
        const input = document.createElement('input');
        input.type = 'checkbox';
        input.value = employee.id;
        const name = employee.employee_code ? `${employee.name} · ${employee.employee_code}` : employee.name;
        const caption = document.createElement('span');
        caption.textContent = name;
        input.addEventListener('change', () => {
            const selected = selectedInputs(employeePicker);
            if (input.checked && selected.length >= 200) {
                input.checked = false;
                employeeStatus.textContent = 'You can select up to 200 employees.';
                return;
            }
            if (input.checked) {
                const hidden = document.createElement('input');
                hidden.type = 'hidden';
                hidden.name = 'employee_ids[]';
                hidden.value = input.value;
                hidden.dataset.audienceValue = '';
                hidden.dataset.label = name;
                selectedEmployees.append(hidden);
            } else {
                selected.find(item => item.value === input.value)?.remove();
            }
            updatePicker(employeePicker);
        });
        label.append(input, caption);
        employeeOptions.append(label);
    }

    async function loadEmployees() {
        if (!dialog.open || !employeeDropdown.open) return;
        const url = new URL(dialog.dataset.employeeUrl, location.href);
        const isBirthday = birthdayMode.value !== 'standard';
        if (isBirthday && !birthdayCompany.value) {
            employeeStatus.textContent = 'Choose a company for this birthday announcement first.';
            return;
        }
        if (isBirthday) url.searchParams.set('birthday_company_id', birthdayCompany.value);
        url.searchParams.set('q', employeeSearch.value.trim());
        url.searchParams.set('page', String(page + 1));
        for (const picker of pickers.filter(picker => picker !== employeePicker)) {
            for (const input of selectedInputs(picker)) {
                url.searchParams.append(`${input.dataset.field ?? picker.dataset.field}[]`, input.value);
            }
        }

        const request = new AbortController();
        pendingSearch = request;
        showMore.disabled = true;
        employeeStatus.textContent = 'Loading employees…';
        try {
            const response = await fetch(url, {headers: {Accept: 'application/json'}, signal: request.signal});
            if (!response.ok) throw Error('Employee lookup failed');
            const result = await response.json();
            if (request.signal.aborted) return;
            for (const employee of result.data) appendEmployeeOption(employee);
            page += 1;
            renderPicker(employeePicker);
            showMore.hidden = !result.has_more;
            employeeStatus.textContent = employeeOptions.children.length ? '' : 'No employees match the current filters.';
        } catch (_) {
            if (request.signal.aborted) return;
            employeeStatus.textContent = 'Employee search is unavailable. Try again.';
            showMore.textContent = 'Retry';
            showMore.hidden = false;
        } finally {
            if (pendingSearch === request) {
                pendingSearch = undefined;
                showMore.disabled = false;
            }
        }
    }

    function resetEmployeeSearch(delay = 0) {
        clearTimeout(searchTimer);
        pendingSearch?.abort();
        pendingSearch = undefined;
        page = 0;
        employeeOptions.replaceChildren();
        showMore.hidden = true;
        showMore.textContent = 'Show more';
        employeeStatus.textContent = '';
        if (dialog.open && employeeDropdown.open) searchTimer = setTimeout(loadEmployees, delay);
    }

    employeeSearch.addEventListener('input', () => resetEmployeeSearch(200));
    employeeDropdown.addEventListener('toggle', () => resetEmployeeSearch());
    showMore.addEventListener('click', () => {
        showMore.textContent = 'Show more';
        loadEmployees();
    });
    birthdayMode.addEventListener('change', () => resetEmployeeSearch());
    birthdayCompany.addEventListener('change', () => resetEmployeeSearch());
    launcher.addEventListener('click', () => {
        dialog.showModal();
        resetEmployeeSearch();
    });
    dialog.querySelectorAll('[data-close-audience]').forEach(button => button.addEventListener('click', () => dialog.close()));
    dialog.addEventListener('close', () => resetEmployeeSearch());
    dialog.addEventListener('click', event => { if (event.target === dialog) dialog.close(); });
    if (dialog.dataset.hasErrors) {
        dialog.showModal();
        if (employeePicker.querySelector('.fv-audience-error')) employeeDropdown.open = true;
    }
})();
