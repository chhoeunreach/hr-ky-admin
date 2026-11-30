(() => {
    const modal = document.getElementById('officeTimeActionModal');
    const table = document.getElementById('officeTimeTable');
    if (!modal || !table || !window.bootstrap?.Modal) return;

    const dialog = window.bootstrap.Modal.getOrCreateInstance(modal);
    const frame = modal.querySelector('[data-office-time-frame]');
    const title = modal.querySelector('.modal-title');
    const notice = document.getElementById('officeTimeActionNotice');
    let trigger;
    let submitting = false;
    let refreshing = false;

    const loadResults = async url => {
        const response = await fetch(url, {
            credentials: 'same-origin',
            cache: 'no-store',
            headers: {'Accept': 'application/json', 'X-Office-Time-Results': '1'},
        });
        if (!response.ok || response.redirected) throw new Error('Unable to load Office Time results');
        return response.json();
    };

    const refreshResults = async () => {
        const url = new URL(window.location.href);
        let results = await loadResults(url);
        const pageChanged = Number(url.searchParams.get('page')) > results.lastPage;
        if (pageChanged) {
            url.searchParams.set('page', results.lastPage);
            results = await loadResults(url);
        }

        const restoreFocus = document.activeElement === trigger;
        table.tBodies[0].outerHTML = results.rows;
        document.getElementById('officeTimePagination').outerHTML = results.pagination;
        document.querySelector('[data-directory-count="officeTimeTable"]').textContent = results.count;
        if (pageChanged) window.history.replaceState(window.history.state, '', url);
        document.dispatchEvent(new CustomEvent('directory:updated'));
        window.feather?.replace();
        if (restoreFocus) table.focus({preventScroll: true});
    };

    document.addEventListener('click', event => {
        if (event.defaultPrevented || event.button > 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        const link = event.target.closest('[data-open-office-time-action]');
        if (!link) return;
        const url = new URL(link.href);
        if (url.origin !== window.location.origin) return;

        event.preventDefault();
        if (refreshing) return;
        url.searchParams.set('office_time_modal', '1');
        trigger = link;
        title.textContent = link.title;
        frame.title = link.title;
        frame.src = url.href;
        dialog.show(link);
    });

    frame.addEventListener('load', async () => {
        submitting = false;
        if (!frame.hasAttribute('src')) return;
        const child = frame.contentDocument;
        if (!child) return;
        const saved = child.querySelector('[data-office-time-saved]');
        if (!saved) {
            child.addEventListener('submit', event => {
                if (submitting) event.preventDefault();
                if (!event.defaultPrevented) submitting = true;
            });
            child.addEventListener('click', event => {
                if (!event.target.closest('[data-office-time-cancel]')) return;
                event.preventDefault();
                dialog.hide();
            });
            return;
        }

        refreshing = true;
        const message = saved.textContent.trim();
        dialog.hide();
        table.setAttribute('aria-busy', 'true');
        notice.textContent = message;
        notice.classList.remove('alert-warning');
        notice.classList.add('alert-success');
        notice.hidden = false;
        try {
            await refreshResults();
        } catch (_) {
            notice.textContent = message + ' ' + modal.dataset.refreshFailed;
            notice.classList.replace('alert-success', 'alert-warning');
        } finally {
            table.removeAttribute('aria-busy');
            refreshing = false;
        }
    });

    modal.addEventListener('hide.bs.modal', event => {
        if (submitting) event.preventDefault();
    });
    modal.addEventListener('hidden.bs.modal', () => {
        frame.removeAttribute('src');
        (trigger?.isConnected ? trigger : table).focus({preventScroll: true});
    });
})();
