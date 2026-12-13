import { useState } from 'react';
import { Check, Icon, usePopover } from './ui.jsx';
import { t } from './api.js';

const TYPE = { text: 'Text', int: 'Number', float: 'Decimal', date: 'Date', bool: 'Yes/No', enum: 'List' };

// All catalogue columns grouped by table, searchable; ticking adds the column at the end of the grid.
export default function ColumnPicker({ columns, selected, defaults, onChange }) {
  const [open, setOpen, ref] = usePopover();
  const [q, setQ] = useState('');
  const sel = new Set(selected);
  const needle = q.trim().toLowerCase();
  // Main entity first, then the user's own columns (calculated / custom), then related tables.
  const lead = [columns[0]?.group, t('Calculations'), t('Custom fields')];
  const groups = new Map(lead.map((g) => [g, []]));
  for (const c of columns) {
    if (needle && !(c.label + ' ' + c.group).toLowerCase().includes(needle)) continue;
    if (!groups.has(c.group)) groups.set(c.group, []);
    groups.get(c.group).push(c);
  }
  // Within a group: primary ID first, then business fields, then technical foreign keys.
  const rank = (c, i) => (i === 0 ? 0 : c.label.endsWith('(ID)') ? 2 : 1);
  for (const [g, cols] of groups) if (!cols.length) groups.delete(g);
  for (const [g, cols] of groups) groups.set(g, cols.map((c, i) => [rank(c, i), i, c]).sort((a, b) => a[0] - b[0] || a[1] - b[1]).map((x) => x[2]));
  const toggle = (id) => onChange(sel.has(id) ? selected.filter((x) => x !== id) : [...selected, id]);
  return (
    <div className="pv-pop-wrap pv-picker" ref={ref}>
      <button className="pv-btn" onClick={() => setOpen(!open)} aria-expanded={open}>
        <Icon n="view_column" /> {t('Columns')} <span className="pv-pill">{selected.length}</span>
      </button>
      {open && (
        <div className="pv-popover pv-picker-pop">
          <div className="pv-input-icon">
            <Icon n="search" />
            <input autoFocus placeholder={t('Find a column…')} value={q} onChange={(e) => setQ(e.target.value)} />
          </div>
          <div className="pv-picker-meta">
            <span>{t('{n} of {total} shown', { n: selected.length, total: columns.length })}</span>
            <button className="pv-link" onClick={() => onChange(defaults)}>{t('Reset to default')}</button>
          </div>
          <div className="pv-picker-list">
            {groups.size === 0 && <div className="pv-empty">{t('No matching column.')}</div>}
            {[...groups].map(([g, cols]) => (
              <div key={g} className="pv-picker-group">
                <div className="pv-group">{g}</div>
                {cols.map((c) => (
                  <div key={c.id} role="checkbox" aria-checked={sel.has(c.id)} tabIndex={0} className={'pv-opt' + (sel.has(c.id) ? ' on' : '')}
                    onClick={() => toggle(c.id)} onKeyDown={(e) => (e.key === ' ' || e.key === 'Enter') && (e.preventDefault(), toggle(c.id))}>
                    <Check on={sel.has(c.id)} />
                    <span className="pv-opt-label">{c.label}</span>
                    {c.editable && <Icon n="edit" className="pv-opt-edit" />}
                    <span className="pv-type">{TYPE[c.type] ? t(TYPE[c.type]) : c.type}</span>
                  </div>
                ))}
              </div>
            ))}
          </div>
        </div>
      )}
    </div>
  );
}
