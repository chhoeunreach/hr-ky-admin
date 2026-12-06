(function () {
    'use strict';

    const initialize = () => {
        const modal = document.getElementById('departmentDeleteModal');
        if (!modal) return;
        const element = name => document.getElementById('departmentDelete' + name);
        const messages = JSON.parse(element('Messages').textContent);
        const confirm = element('Confirm');
        const refresh = element('Refresh');
        const remove = element('RemovePositions');
        const unlink = element('UnlinkRecords');
        const confirmName = element('ConfirmName');
        const modeMerge = element('ModeMerge');
        const modeDirect = element('ModeDirect');
        const mergeTargetWrap = element('MergeTargetWrap');
        const mergeTarget = element('MergeTarget');
        const mergeSummary = element('MergeSummary');
        const confirmNameWrap = element('ConfirmNameWrap');
        const directSection = element('DirectSection');
        let url = '';
        let preview = null;
        let controller = null;
        let version = 0;
        let deleting = false;
        let correcting = false;
        let editingPositions = 0;
        let returnFromEmployees = false;

        const isMergeMode = () => Boolean(modeMerge && modeMerge.checked);

        const syncModeUI = () => {
            const merging = isMergeMode();
            if (mergeTargetWrap) mergeTargetWrap.hidden = !merging;
            if (confirmNameWrap) confirmNameWrap.hidden = merging;
            if (directSection) directSection.hidden = merging;
            if (element('FooterCorrections')) {
                element('FooterCorrections').hidden = merging || (!preview?.can_change_positions && !preview?.can_change_employees);
            }
            confirm.textContent = merging ? (messages.mergeButton || 'Merge Data & Delete') : (messages.deleteButton || 'Delete department');
            confirm.classList.toggle('btn-primary', merging);
            confirm.classList.toggle('btn-danger', !merging);
            updateConfirm();
        };

        const updateConfirm = () => {
            if (isMergeMode()) {
                confirm.disabled = deleting || correcting || editingPositions > 0 || !preview
                    || !mergeTarget || !mergeTarget.value;
                return;
            }
            const nameMatches = confirmName.value.trim().toLocaleLowerCase() === String(preview?.name || '').trim().toLocaleLowerCase();
            confirm.disabled = deleting || correcting || editingPositions > 0 || !preview
                || !nameMatches
                || preview.blockers.some(blocker => !blocker.can_unlink || !unlink.checked)
                || (preview.positions_count > 0 && (!preview.can_remove_positions || !remove.checked));
        };

        const showError = message => {
            element('Error').textContent = message;
            element('Error').hidden = false;
        };

        const editPosition = async (position, row, button) => {
            if (correcting || editingPositions) return;
            ++editingPositions; updateConfirm(); button.disabled = true;
            const form = document.createElement('form'); form.className = 'border-top mt-2 pt-2';
            const label = document.createElement('label'); label.className = 'form-label small'; label.textContent = messages.department;
            const select = document.createElement('select'); select.className = 'form-select mb-2'; select.required = true;
            select.id = `move-position-${position.id}`; label.htmlFor = select.id;
            const error = document.createElement('p'); error.className = 'text-danger small mb-2'; error.hidden = true;
            const save = document.createElement('button'); save.type = 'submit'; save.className = 'btn btn-primary btn-sm me-2'; save.textContent = messages.save; save.disabled = true;
            const cancel = document.createElement('button'); cancel.type = 'button'; cancel.className = 'btn btn-outline-secondary btn-sm'; cancel.textContent = messages.cancel;
            form.append(label, select, error, save, cancel); row.append(form);
            const close = () => {
                if (window.jQuery(select).hasClass('select2-hidden-accessible')) window.jQuery(select).select2('destroy');
                form.remove(); button.disabled = false; editingPositions = 0; updateConfirm();
            };
            cancel.addEventListener('click', () => {if (!correcting) close();});
            window.jQuery(select).on('change', () => {save.disabled = !select.value || correcting;});
            try {
                const response = await fetch(position.assignment_url, {headers: {Accept: 'application/json'}});
                const data = await response.json();
                if (!response.ok) throw new Error(data.message || messages.failed);
                select.add(new Option(messages.department, ''));
                data.departments.forEach(department => select.add(new Option(department.dept_name, department.id)));
                window.jQuery(select).select2({width: '100%', dropdownParent: window.jQuery(modal)});
                if (!data.departments.length) {error.textContent = messages.noDepartments; error.hidden = false;}
            } catch (failure) {error.textContent = failure.message || messages.failed; error.hidden = false;}
            form.addEventListener('submit', async event => {
                event.preventDefault(); if (save.disabled) return;
                correcting = true; updateConfirm(); save.disabled = true; cancel.disabled = true; refresh.disabled = true;
                try {
                    const response = await fetch(position.assignment_url, {
                        method: 'PATCH', headers: {Accept: 'application/json', 'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content},
                        body: JSON.stringify({department_id: select.value}),
                    });
                    const data = await response.json();
                    if (!response.ok) throw new Error(Object.values(data.errors || {}).flat()[0] || data.message || messages.failed);
                    close();
                    document.dispatchEvent(new CustomEvent('department:positions-changed'));
                    await load();
                } catch (failure) {error.textContent = failure.message || messages.failed; error.hidden = false;}
                finally {correcting = false; save.disabled = !select.value; cancel.disabled = false; refresh.disabled = false; updateConfirm();}
            });
        };

        const populateMergeTargets = targets => {
            if (!mergeTarget) return;
            if (window.jQuery && window.jQuery(mergeTarget).hasClass('select2-hidden-accessible')) {
                window.jQuery(mergeTarget).select2('destroy');
            }
            mergeTarget.innerHTML = '';
            mergeTarget.add(new Option(messages.mergePlaceholder || '-- Select target department --', ''));
            (targets || []).forEach(target => {
                const prefix = target.suggested ? ('⭐ ' + (messages.mergeSuggested || 'Suggested') + ': ') : '';
                const branchText = target.branches_count ? `${target.branches_count} branch(es)` : '';
                const empText = `${target.employees_count} emp(s)`;
                const label = `${prefix}${target.name} (${[branchText, empText].filter(Boolean).join(' · ')})`;
                mergeTarget.add(new Option(label, target.id));
            });
            if (window.jQuery && window.jQuery.fn.select2) {
                window.jQuery(mergeTarget).select2({
                    width: '100%',
                    dropdownParent: window.jQuery(modal),
                    placeholder: messages.mergePlaceholder || '-- Select target department --',
                });
                window.jQuery(mergeTarget).off('change.deptMerge').on('change.deptMerge', updateConfirm);
            }
        };

        const render = data => {
            element('Name').textContent = data.name;
            confirmName.value = '';
            element('ConfirmNameHelp').textContent = messages.confirmNameHelp.replace(':name', data.name);
            element('Scope').textContent = messages.scope.replace(':count', data.departments_count);
            const assignmentCards = (data.assignments || []).map(assignment => {
                const card = document.createElement('div');
                card.className = 'border rounded px-3 py-2 d-flex align-items-center justify-content-between gap-3';
                const info = document.createElement('div');
                const branch = document.createElement('div'); branch.className = 'fw-semibold'; branch.textContent = assignment.branch;
                const employees = document.createElement('small'); employees.className = 'text-muted';
                employees.textContent = messages.branchEmployees.replace(':count', assignment.employee_count);
                info.append(branch, employees); card.append(info);
                if (data.assignments.length > 1) {
                    const button = document.createElement('button'); button.type = 'button';
                    button.className = 'btn btn-sm btn-outline-danger'; button.textContent = messages.removeBranch;
                    button.disabled = Number(assignment.employee_count) > 0;
                    if (button.disabled) button.title = messages.employeesFirst;
                    button.addEventListener('click', () => {url = assignment.delete_url; load();});
                    card.append(button);
                }
                return card;
            });
            element('Branches').replaceChildren(...assignmentCards);
            element('BranchScopeHelp').hidden = (data.assignments || []).length < 2;
            element('PositionCount').textContent = data.positions_count;
            const rows = data.positions.map(position => {
                const row = document.createElement('li'); row.className = 'list-group-item';
                row.textContent = [position.name, position.branch, !position.active && messages.inactive].filter(Boolean).join(' — ');
                if (data.can_change_positions && position.assignment_url) {
                    const button = document.createElement('button'); button.type = 'button';
                    button.className = 'btn btn-outline-primary btn-sm d-block mt-2'; button.textContent = messages.move;
                    button.disabled = position.assigned_employees > 0;
                    if (button.disabled) button.title = messages.employeesFirst;
                    button.addEventListener('click', () => editPosition(position, row, button)); row.append(button);
                }
                return row;
            });
            if (!rows.length) {
                const row = document.createElement('li'); row.className = 'list-group-item text-muted'; row.textContent = messages.empty;
                rows.push(row);
            }
            element('Positions').replaceChildren(...rows);
            element('BlockerList').replaceChildren(...data.blockers.map(blocker => {
                const row = document.createElement('li'); row.textContent = `${blocker.label}: ${blocker.count}`
                    + (blocker.can_unlink ? ' · ' + messages.canUnlink : ''); return row;
            }));
            element('Blockers').hidden = data.blockers.length === 0;
            element('Corrections').hidden = !data.can_change_positions && !data.can_change_employees;
            element('CorrectEmployees').hidden = !data.can_change_employees;
            element('CorrectPositions').hidden = !data.can_change_positions || !data.positions_count;
            element('RemoveOption').hidden = !data.positions_count || !data.can_remove_positions;
            element('Permission').hidden = !data.positions_count || data.can_remove_positions;
            remove.checked = false;
            remove.disabled = data.blockers.some(blocker => !blocker.can_unlink);
            const unlinkable = data.blockers.filter(blocker => blocker.can_unlink);
            element('UnlinkOption').hidden = unlinkable.length === 0;
            element('UnlinkCount').textContent = unlinkable.reduce((total, blocker) => total + blocker.count, 0);
            unlink.checked = false;

            populateMergeTargets(data.merge_targets || []);
            if (mergeSummary) {
                const totalEmps = (data.assignments || []).reduce((sum, a) => sum + Number(a.employee_count || 0), 0);
                const totalRecords = (data.blockers || []).reduce((sum, b) => sum + Number(b.count || 0), 0);
                mergeSummary.textContent = (messages.mergeAutoSummary || '')
                    .replace(':employees', totalEmps)
                    .replace(':positions', data.positions_count || 0)
                    .replace(':records', totalRecords);
                mergeSummary.hidden = !messages.mergeAutoSummary;
            }
            const hasTargets = (data.merge_targets || []).length > 0;
            const hasDataToMerge = data.blockers.length > 0 || data.positions_count > 0;
            if (modeMerge && modeDirect) {
                modeMerge.disabled = !hasTargets;
                modeMerge.checked = hasTargets && hasDataToMerge;
                modeDirect.checked = !modeMerge.checked;
            }

            element('Details').hidden = false;
            syncModeUI();
            if (!isMergeMode()) {
                confirmName.focus();
            }
        };

        const load = async () => {
            const requestVersion = ++version;
            controller?.abort(); controller = new AbortController();
            element('Positions').querySelectorAll('select.select2-hidden-accessible').forEach(select => window.jQuery(select).select2('destroy'));
            editingPositions = 0;
            preview = null; updateConfirm();
            element('Loading').hidden = false; element('Error').hidden = true; element('Details').hidden = true;
            refresh.disabled = true;
            try {
                const response = await fetch(url, {headers: {Accept: 'application/json'}, signal: controller.signal});
                const data = await response.json();
                if (requestVersion !== version) return;
                if (!response.ok) throw new Error(data.message || messages.failed);
                preview = data; render(data);
            } catch (error) {
                if (requestVersion === version && error.name !== 'AbortError') showError(error.message || messages.failed);
            } finally {
                if (requestVersion === version) {element('Loading').hidden = true; refresh.disabled = false;}
            }
        };

        document.addEventListener('click', event => {
            const link = event.target.closest('.deleteBranch[data-href]');
            if (!link) return;
            event.preventDefault(); url = link.dataset.href;
            window.bootstrap.Modal.getOrCreateInstance(modal).show();
            load();
        });
        refresh.addEventListener('click', load);
        if (modeMerge) modeMerge.addEventListener('change', syncModeUI);
        if (modeDirect) modeDirect.addEventListener('change', syncModeUI);
        if (mergeTarget) mergeTarget.addEventListener('change', updateConfirm);
        element('CorrectPositions').addEventListener('click', () => {
            element('Positions').scrollIntoView({behavior: 'smooth', block: 'start'});
            element('Positions').querySelector('button:not(:disabled)')?.focus();
        });
        element('CorrectEmployees').addEventListener('click', () => {
            if (!preview || correcting || deleting) return;
            const employeesUrl = preview.employees_url;
            returnFromEmployees = true;
            modal.addEventListener('hidden.bs.modal', () => {
                document.dispatchEvent(new CustomEvent('department:open-employees', {detail: {url: employeesUrl}}));
            }, {once: true});
            window.bootstrap.Modal.getOrCreateInstance(modal).hide();
        });
        document.addEventListener('department:employees-closed', () => {
            if (!returnFromEmployees) return;
            returnFromEmployees = false;
            window.bootstrap.Modal.getOrCreateInstance(modal).show(); load();
        });
        document.addEventListener('department:employees-changed', () => {
            if (modal.classList.contains('show') && !deleting) load();
        });
        remove.addEventListener('change', updateConfirm);
        unlink.addEventListener('change', updateConfirm);
        confirmName.addEventListener('input', updateConfirm);
        confirm.addEventListener('click', async () => {
            if (confirm.disabled) return;
            deleting = true; updateConfirm(); refresh.disabled = true; element('Error').hidden = true;
            const payload = isMergeMode()
                ? {merge_target_id: Number(mergeTarget.value)}
                : {remove_positions: remove.checked, unlink_records: unlink.checked};
            try {
                const response = await fetch(url, {
                    method: 'DELETE',
                    headers: {Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content},
                    body: JSON.stringify(payload),
                });
                const data = await response.json();
                if (!response.ok) throw new Error(data.message || messages.failed);
                deleting = false;
                window.bootstrap.Modal.getOrCreateInstance(modal).hide();
                document.dispatchEvent(new CustomEvent('department:deleted', {detail: data}));
            } catch (error) {
                showError(error.message || messages.failed);
            } finally {
                deleting = false; refresh.disabled = false; updateConfirm();
            }
        });
        modal.addEventListener('hide.bs.modal', event => {if (deleting || correcting) event.preventDefault();});
        modal.addEventListener('hidden.bs.modal', () => {++version; controller?.abort(); preview = null;});
    };

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initialize);
    else initialize();
})();
