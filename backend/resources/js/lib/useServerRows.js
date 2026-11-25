import { useCallback, useEffect, useRef, useState } from 'react';
import { router } from '@inertiajs/react';

/**
 * Rows for a server-side list (ResourceTable `endpoint`, backed by
 * App\Support\ServerTable\ServerTableQuery on the server).
 *
 * DataTable reports what the reader asked for — page, sort, search, column
 * filters — through `onStateChange`; this turns it into a query string, fetches
 * that page, and hands back `{ rows, rowCount, loading, error }`.
 *
 * - Typing in the search box or a filter would fire a request per keystroke, so
 *   requests wait for a short pause; paging and sorting go out at once.
 * - A slower, older response must never overwrite a newer one: the previous
 *   request is aborted when a new one starts.
 * - After any Inertia visit that stays on this page (a create, edit or delete
 *   that redirects back), the current page is fetched again.
 */
const TYPING_DELAY_MS = 250;

export function serverQuery({ pageIndex, pageSize, sorting, globalFilter, columnFilters }) {
    const params = new URLSearchParams();
    params.set('page', String(pageIndex + 1));
    params.set('per_page', String(pageSize));

    if (sorting?.length) {
        params.set('sort', sorting.map((s) => (s.desc ? `-${s.id}` : s.id)).join(','));
    }
    if (globalFilter) params.set('search', globalFilter);

    for (const { id, value } of columnFilters ?? []) {
        if (value === undefined || value === null || value === '') continue;
        if (typeof value === 'object') {
            for (const [part, v] of Object.entries(value)) {
                if (v !== undefined && v !== null && v !== '') params.set(`filters[${id}][${part}]`, String(v));
            }
        } else {
            params.set(`filters[${id}]`, String(value));
        }
    }

    return params.toString();
}

export function useServerRows(endpoint) {
    const [result, setResult] = useState({ rows: [], rowCount: 0, loading: !!endpoint, error: null });
    const lastState = useRef(null);
    // null until the table's first report, which loads page 1 without a delay.
    const lastTyped = useRef(null);
    const timer = useRef(null);
    const controller = useRef(null);

    const fetchPage = useCallback(async (state) => {
        if (!endpoint) return;
        controller.current?.abort();
        const abort = new AbortController();
        controller.current = abort;
        setResult((r) => ({ ...r, loading: true, error: null }));

        try {
            const separator = endpoint.includes('?') ? '&' : '?';
            const response = await fetch(`${endpoint}${separator}${serverQuery(state)}`, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
                signal: abort.signal,
            });
            if (!response.ok) throw new Error(`HTTP ${response.status}`);
            const body = await response.json();
            setResult({ rows: body.data ?? [], rowCount: body.total ?? 0, loading: false, error: null });
        } catch (error) {
            if (error.name === 'AbortError') return;
            setResult((r) => ({ ...r, loading: false, error }));
        }
    }, [endpoint]);

    const onStateChange = useCallback((state) => {
        lastState.current = state;
        // Only typing waits; a page or sort click should answer immediately.
        const typed = lastTyped.current !== null
            && (state.globalFilter !== lastTyped.current.globalFilter
                || state.columnFilters !== lastTyped.current.columnFilters);
        lastTyped.current = { globalFilter: state.globalFilter, columnFilters: state.columnFilters };

        clearTimeout(timer.current);
        if (typed) {
            timer.current = setTimeout(() => fetchPage(state), TYPING_DELAY_MS);
        } else {
            fetchPage(state);
        }
    }, [fetchPage]);

    const reload = useCallback(() => {
        if (lastState.current) fetchPage(lastState.current);
    }, [fetchPage]);

    // A create/edit/delete that redirects back here changes the rows without
    // remounting the table, so refresh the page on every completed visit.
    useEffect(() => {
        if (!endpoint) return undefined;
        return router.on('success', reload);
    }, [endpoint, reload]);

    useEffect(() => () => {
        clearTimeout(timer.current);
        controller.current?.abort();
    }, []);

    return { ...result, onStateChange, reload };
}
