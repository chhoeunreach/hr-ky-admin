/* Loads the monthly attendance rows in chunks as the user scrolls ("All" rows mode). */
window.createMonthlyRowLoader = function ({ onRowsAdded }) {
    const loadAllSize = 100;
    let status = null;
    let body = null;
    let observer = null;
    let pending = null;

    const hasMore = () => !!status && Number(status.dataset.offset) < Number(status.dataset.total);

    const setState = (state) => {
        status.dataset.state = state;
        status.hidden = state === 'done';
        status.querySelector('[data-lazy-loading]').hidden = state !== 'loading';
        status.querySelector('[data-lazy-retry]').hidden = state !== 'failed';
    };

    // Re-observing makes the browser report again, so a still-visible marker loads the next chunk.
    const watch = () => {
        observer?.disconnect();
        if (hasMore()) {
            observer?.observe(status);
        }
    };

    const fetchRows = async (limit) => {
        const currentStatus = status;
        const currentBody = body;
        const params = new URLSearchParams(currentStatus.dataset.query);
        params.set('offset', currentStatus.dataset.offset);
        params.set('limit', limit);
        setState('loading');

        try {
            const response = await fetch(`${window.location.pathname}?${params}`, {
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'text/html' },
            });
            // An expired session redirects to the login page, which must not be read as rows.
            if (!response.ok || response.redirected) {
                throw new Error('Unable to load more monthly attendance rows.');
            }

            const template = document.createElement('template');
            template.innerHTML = await response.text();
            if (currentStatus !== status) {
                return false;
            }

            const rows = Array.from(template.content.querySelectorAll('tr[data-monthly-employee-row]'));
            const loadedIds = new Set(Array.from(currentBody.querySelectorAll('tr[data-monthly-employee-row]'),
                (row) => row.dataset.monthlyEmployeeRow));
            currentBody.append(...rows.filter((row) => !loadedIds.has(row.dataset.monthlyEmployeeRow)));

            const offset = rows.length ? Number(currentStatus.dataset.offset) + rows.length : Number(currentStatus.dataset.total);
            currentStatus.dataset.offset = offset;
            const count = document.getElementById('monthlyLoadedCount');
            if (count) {
                count.textContent = Math.min(offset, Number(currentStatus.dataset.total));
            }
            setState(hasMore() ? 'idle' : 'done');
            onRowsAdded();
            return true;
        } catch (error) {
            console.error(error);
            if (currentStatus === status) {
                setState('failed');
            }
            return false;
        }
    };

    const loadNext = (limit) => {
        if (!hasMore()) {
            return Promise.resolve(true);
        }
        if (!pending) {
            const request = fetchRows(limit).then((loaded) => {
                if (pending === request) {
                    pending = null;
                }
                return loaded;
            });
            pending = request;
        }
        return pending;
    };

    const loadMore = async () => {
        observer?.disconnect();
        if (await loadNext(status.dataset.limit)) {
            watch();
        }
    };

    /** Resolves to true only when every row of the current results is in the table. */
    const loadAll = async () => {
        while (hasMore()) {
            if (!await loadNext(loadAllSize)) {
                return false;
            }
        }
        return true;
    };

    /** Call again whenever the results block is replaced. */
    const init = () => {
        observer?.disconnect();
        pending = null;
        status = document.getElementById('monthlyLazyStatus');
        body = document.querySelector('.monthly-attendance-table tbody');
        if (!status) {
            return;
        }

        status.querySelector('[data-lazy-retry]').addEventListener('click', loadMore);
        observer = new IntersectionObserver((entries) => {
            if (entries.some((entry) => entry.isIntersecting)) {
                loadMore();
            }
        }, { rootMargin: '1500px 0px' });
        watch();
    };

    return { init, hasMore, loadAll };
};
