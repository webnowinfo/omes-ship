import { Icon } from '@openmes/ui';
import { __ } from '../../lib/i18n';

/**
 * A small tree (zones, systems) drawn as an indented table. `rows` come in
 * display order with a `depth`; `columns` render the cells after the code.
 */
export default function TreeTable({ rows, columns, onEdit, onDelete, codeCell, empty }) {
    if (rows.length === 0) {
        return <p className="bg-om-card border border-om-line rounded-om px-4 py-3 text-[13px] text-om-muted">{empty}</p>;
    }

    return (
        <div className="bg-om-card border border-om-line rounded-om overflow-x-auto">
            <table className="w-full text-[13px]">
                <thead className="text-left text-[11.5px] uppercase tracking-wide text-om-faint">
                    <tr>
                        <th className="px-4 py-2">{__('Code')}</th>
                        {columns.map((c) => <th key={c.key} className={`px-4 py-2 ${c.align === 'right' ? 'text-right' : ''}`}>{c.label}</th>)}
                        <th className="px-4 py-2" />
                    </tr>
                </thead>
                <tbody className="divide-y divide-om-line">
                    {rows.map((r) => (
                        <tr key={r.id}>
                            <td className="px-4 py-1.5 whitespace-nowrap" style={{ paddingLeft: `${16 + r.depth * 20}px` }}>
                                {r.depth > 0 && <span className="text-om-faint mr-1">└</span>}
                                {codeCell ? codeCell(r) : <span className="font-mono text-om-ink">{r.code}</span>}
                            </td>
                            {columns.map((c) => <td key={c.key} className={`px-4 py-1.5 ${c.align === 'right' ? 'text-right tabular-nums' : ''}`}>{c.render ? c.render(r) : (r[c.key] ?? '—')}</td>)}
                            <td className="px-4 py-1.5 text-right whitespace-nowrap">
                                <button type="button" className="text-om-muted hover:text-om-ink" onClick={() => onEdit(r)} title={__('Edit')}><Icon name="square-pen" size={15} /></button>
                                <button type="button" className="text-om-faint hover:text-om-blocked ml-2" onClick={() => onDelete(r)} title={__('Delete')}><Icon name="trash-2" size={15} /></button>
                            </td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}
