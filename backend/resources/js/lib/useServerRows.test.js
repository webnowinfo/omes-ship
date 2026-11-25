import { describe, expect, it } from 'vitest';
import { serverQuery } from './useServerRows';

// The table state → query string that ServerTableRequest / ServerTableQuery
// read. Both sides must agree on these names and shapes.
const base = { pageIndex: 0, pageSize: 50, sorting: [], globalFilter: '', columnFilters: [] };
const parse = (state) => Object.fromEntries(new URLSearchParams(serverQuery({ ...base, ...state })));

describe('serverQuery', () => {
    it('sends a 1-based page and the page size', () => {
        expect(parse({ pageIndex: 2, pageSize: 25 })).toEqual({ page: '3', per_page: '25' });
    });

    it('joins multi-column sorting, descending with a minus', () => {
        expect(parse({ sorting: [{ id: 'grade', desc: false }, { id: 'thickness', desc: true }] }).sort)
            .toBe('grade,-thickness');
    });

    it('sends the search box only when it holds something', () => {
        expect(parse({}).search).toBeUndefined();
        expect(parse({ globalFilter: 'AH36' }).search).toBe('AH36');
    });

    it('encodes every filter-row shape', () => {
        const query = parse({
            columnFilters: [
                { id: 'name', value: 'plate' },
                { id: 'status', value: { eq: 'released' } },
                { id: 'thickness', value: { num: '>10' } },
                { id: 'received_at', value: { from: '2026-11-01', to: '2026-11-30' } },
            ],
        });

        expect(query).toMatchObject({
            'filters[name]': 'plate',
            'filters[status][eq]': 'released',
            'filters[thickness][num]': '>10',
            'filters[received_at][from]': '2026-11-01',
            'filters[received_at][to]': '2026-11-30',
        });
    });

    it('drops empty filters and empty parts of a range', () => {
        const query = parse({
            columnFilters: [
                { id: 'name', value: '' },
                { id: 'received_at', value: { from: '2026-11-01', to: '' } },
            ],
        });

        expect(query['filters[name]']).toBeUndefined();
        expect(query['filters[received_at][from]']).toBe('2026-11-01');
        expect(query['filters[received_at][to]']).toBeUndefined();
    });
});
