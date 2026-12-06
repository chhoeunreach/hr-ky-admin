(function () {
    'use strict';

    const initialize = () => {
        const modal = document.getElementById('leaveTypeDeleteModal');
        if (!modal) return;
        const el = name => document.getElementById('leaveTypeDelete' + name);
        const messages = JSON.parse(el('Messages').textContent);
        const confirmBtn = el('Confirm');
        const refreshBtn = el('Refresh');
        const confirmName = el('ConfirmName');
        const modeMerge = el('ModeMerge');
        const modeDirect = el('ModeDirect');
        const mergeTargetWrap = el('MergeTargetWrap');
        const mergeTarget = el('MergeTarget');
        const mergeSummary = el('MergeSummary');
        const confirmNameWrap = el('ConfirmNameWrap');
        const directSection = el('DirectSection');
        let url = '';
        let preview = null;
        let deleting = false;
        let controller = null;
        let version = 0;

        const isMergeMode = () => Boolean(modeMerge && modeMerge.checked);

        const updateConfirm = () => {
            if (isMergeMode()) {
                confirmBtn.disabled = deleting || !preview || !mergeTarget || !mergeTarget.value;
                return;
            }
            const nameMatches = confirmName.value.trim().toLocaleLowerCase() === String(preview?.name || '').trim().toLocaleLowerCase();
            confirmBtn.disabled = deleting || !preview || !nameMatches || (preview.blockers || []).length > 0;
        };

        const syncModeUI = () => {
            const merging = isMergeMode();
            if (mergeTargetWrap) mergeTargetWrap.hidden = !merging;
            if (confirmNameWrap) confirmNameWrap.hidden = merging;
            if (directSection) directSection.hidden = merging;
            confirmBtn.textContent = merging ? (messages.mergeButton || 'Merge Data & Delete') : (messages.deleteButton || 'Delete');
            confirmBtn.classList.toggle('btn-primary', merging);
            confirmBtn.classList.toggle('btn-danger', !merging);
            updateConfirm();
        };

        const populateMergeTargets = targets => {
            if (!mergeTarget) return;
            if (window.jQuery && window.jQuery(mergeTarget).hasClass('select2-hidden-accessible')) {
                window.jQuery(mergeTarget).select2('destroy');
            }
            mergeTarget.innerHTML = '';
            mergeTarget.add(new Option(messages.mergePlaceholder || '-- Select target --', ''));
            (targets || []).forEach(target => {
                const prefix = target.suggested ? ('⭐ ' + (messages.mergeSuggested || 'Suggested') + ': ') : '';
                const label = `${prefix}${target.name} (${target.branches_count} branch · ${target.requests_count} req)`;
                mergeTarget.add(new Option(label, target.id));
            });
            if (window.jQuery && window.jQuery.fn.select2) {
                window.jQuery(mergeTarget).select2({
                    width: '100%',
                    dropdownParent: window.jQuery(modal),
                    placeholder: messages.mergePlaceholder || '-- Select target --',
                });
                window.jQuery(mergeTarget).off('change.ltMerge').on('change.ltMerge', updateConfirm);
            }
        };

        const showError = msg => {
            el('Error').textContent = msg;
            el('Error').hidden = false;
        };

        const render = data => {
            el('Name').textContent = data.name;
            confirmName.value = '';
            el('ConfirmNameHelp').textContent = (messages.confirmNameHelp || '').replace(':name', data.name);
            el('Scope').textContent = (messages.scope || '').replace(':count', data.count);

            const cards = (data.assignments || []).map(a => {
                const card = document.createElement('div');
                card.className = 'border rounded px-3 py-2 d-flex align-items-center justify-content-between gap-3';
                const info = document.createElement('div');
                const branch = document.createElement('div'); branch.className = 'fw-semibold'; branch.textContent = a.branch;
                const reqText = document.createElement('small'); reqText.className = 'text-muted';
                reqText.textContent = (messages.requestsCount || ':count requests').replace(':count', a.requests_count)
                    + (a.leave_allocated ? ` · ${a.leave_allocated} days` : '');
                info.append(branch, reqText);
                card.append(info);
                if (data.assignments.length > 1) {
                    const btn = document.createElement('button');
                    btn.type = 'button';
                    btn.className = 'btn btn-sm btn-outline-danger';
                    btn.textContent = messages.removeBranch || 'Remove branch';
                    btn.addEventListener('click', () => { url = a.delete_url; load(); });
                    card.append(btn);
                }
                return card;
            });
            el('Branches').replaceChildren(...cards);

            el('BlockerList').replaceChildren(...(data.blockers || []).map(b => {
                const li = document.createElement('li');
                li.textContent = `${b.label}: ${b.count}`;
                return li;
            }));
            el('Blockers').hidden = (data.blockers || []).length === 0;

            populateMergeTargets(data.merge_targets || []);
            if (mergeSummary) {
                mergeSummary.textContent = (messages.mergeAutoSummary || '')
                    .replace(':requests', data.requests_count || 0)
                    .replace(':allocations', data.allocations_count || 0)
                    .replace(':approvals', data.approvals_count || 0);
                mergeSummary.hidden = !messages.mergeAutoSummary;
            }

            const hasTargets = (data.merge_targets || []).length > 0;
            const hasUsage = (data.blockers || []).length > 0;
            if (modeMerge && modeDirect) {
                modeMerge.disabled = !hasTargets;
                modeMerge.checked = hasTargets && hasUsage;
                modeDirect.checked = !modeMerge.checked;
            }

            el('Details').hidden = false;
            syncModeUI();
            if (!isMergeMode()) confirmName.focus();
        };

        const load = async () => {
            const reqVer = ++version;
            controller?.abort();
            controller = new AbortController();
            preview = null;
            updateConfirm();
            el('Loading').hidden = false;
            el('Error').hidden = true;
            el('Details').hidden = true;
            refreshBtn.disabled = true;
            try {
                const resp = await fetch(url, { headers: { Accept: 'application/json' }, signal: controller.signal });
                const data = await resp.json();
                if (reqVer !== version) return;
                if (!resp.ok) throw new Error(data.message || messages.failed);
                preview = data;
                render(data);
            } catch (err) {
                if (reqVer === version && err.name !== 'AbortError') showError(err.message || messages.failed);
            } finally {
                if (reqVer === version) {
                    el('Loading').hidden = true;
                    refreshBtn.disabled = false;
                }
            }
        };

        document.addEventListener('click', event => {
            const link = event.target.closest('.deleteLeaveType[data-href]');
            if (!link) return;
            event.preventDefault();
            url = link.dataset.href;
            window.bootstrap.Modal.getOrCreateInstance(modal).show();
            load();
        });

        refreshBtn.addEventListener('click', load);
        if (modeMerge) modeMerge.addEventListener('change', syncModeUI);
        if (modeDirect) modeDirect.addEventListener('change', syncModeUI);
        if (mergeTarget) mergeTarget.addEventListener('change', updateConfirm);
        confirmName.addEventListener('input', updateConfirm);

        confirmBtn.addEventListener('click', async () => {
            if (confirmBtn.disabled) return;
            deleting = true;
            updateConfirm();
            refreshBtn.disabled = true;
            el('Error').hidden = true;
            const payload = isMergeMode() ? { merge_target_id: Number(mergeTarget.value) } : {};
            try {
                const resp = await fetch(url, {
                    method: 'DELETE',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    },
                    body: JSON.stringify(payload),
                });
                const data = await resp.json();
                if (!resp.ok) throw new Error(data.message || messages.failed);
                deleting = false;
                window.bootstrap.Modal.getOrCreateInstance(modal).hide();
                if (typeof Swal !== 'undefined') {
                    Swal.fire({
                        icon: 'success',
                        title: '{{ __("index.success") ?? "Success" }}',
                        text: data.message,
                    }).then(() => window.location.reload());
                } else {
                    window.location.reload();
                }
            } catch (err) {
                showError(err.message || messages.failed);
            } finally {
                deleting = false;
                refreshBtn.disabled = false;
                updateConfirm();
            }
        });

        modal.addEventListener('hide.bs.modal', event => { if (deleting) event.preventDefault(); });
        modal.addEventListener('hidden.bs.modal', () => { ++version; controller?.abort(); preview = null; });
    };

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initialize);
    else initialize();
})();
