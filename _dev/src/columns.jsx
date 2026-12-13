import { useGridFilter } from 'ag-grid-react';
import { config, t } from './api.js';
import { Check, Icon } from './ui.jsx';

const num = new Intl.NumberFormat(config.locale || 'fr-FR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const dt = (v) => {
  if (!v) return '';
  const d = new Date(v.replace(' ', 'T'));
  if (isNaN(d)) return v;
  return v.length > 10 && !v.endsWith('00:00:00') ? d.toLocaleString(config.locale) : d.toLocaleDateString(config.locale);
};

// Server-side filters: the grid only stores the model, PHP does the filtering.
function EnumFilter({ model, onModelChange, colDef }) {
  useGridFilter({ doesFilterPass: () => true });
  const opts = colDef.context.options || [];
  const sel = new Set(model?.values || []);
  const toggle = (v) => {
    const next = new Set(sel);
    next.has(v) ? next.delete(v) : next.add(v);
    onModelChange(next.size ? { filterType: 'enum', values: [...next] } : null);
  };
  return (
    <div className="pv-app pv-filter">
      <div className="pv-filter-list">
        {opts.map((o) => (
          <div key={o.value} role="checkbox" aria-checked={sel.has(o.value)} tabIndex={0} className={'pv-opt' + (sel.has(o.value) ? ' on' : '')}
            onClick={() => toggle(o.value)} onKeyDown={(e) => (e.key === ' ' || e.key === 'Enter') && (e.preventDefault(), toggle(o.value))}>
            <Check on={sel.has(o.value)} />
            {o.color && <span className="pv-dot" style={{ background: o.color }} />}
            <span className="pv-opt-label">{o.label}</span>
          </div>
        ))}
      </div>
      <div className="pv-filter-foot">
        <span className="pv-muted">{sel.size ? t('{n} selected', { n: sel.size }) : t('All')}</span>
        {sel.size > 0 && <button className="pv-link" onClick={() => onModelChange(null)}>{t('Clear')}</button>}
      </div>
    </div>
  );
}

function BoolFilter({ model, onModelChange }) {
  useGridFilter({ doesFilterPass: () => true });
  const v = model ? String(model.value) : '';
  const opts = [['', t('All')], ['1', t('Yes')], ['0', t('No')]];
  return (
    <div className="pv-app pv-filter">
      <div className="pv-seg">
        {opts.map(([k, l]) => (
          <button key={k} className={v === k ? 'active' : ''} onClick={() => onModelChange(k === '' ? null : { filterType: 'bool', value: k === '1' ? 1 : 0 })}>{l}</button>
        ))}
      </div>
    </div>
  );
}

function EnumCell({ value, colDef }) {
  if (value === null || value === undefined || value === '') return '';
  const o = colDef.context.byValue.get(value);
  if (!o) return String(value);
  return o.color ? <span className="pv-badge" style={{ background: o.color }}>{o.label}</span> : o.label;
}

// Same check / cross icons as PrestaShop's own grids.
const BoolCell = ({ value }) => (value === null || value === undefined ? '' : <Icon n={value ? 'check' : 'clear'} className={value ? 'pv-yes' : 'pv-no'} />);

function IdCell({ value, context }) {
  const href = config.detailLinks[context.entity]?.replace('999999999', value);
  return href ? <a href={href} target="_blank" rel="noreferrer" className="pv-id">{value}</a> : value;
}

const textFilter = { filterOptions: ['contains', 'notContains', 'equals', 'notEqual', 'startsWith', 'endsWith', 'blank', 'notBlank'], maxNumConditions: 2, debounceMs: 400 };
const numberFilter = { filterOptions: ['equals', 'notEqual', 'greaterThan', 'greaterThanOrEqual', 'lessThan', 'lessThanOrEqual', 'inRange', 'blank'], maxNumConditions: 2, debounceMs: 400 };
const dateFilter = { filterOptions: ['equals', 'notEqual', 'greaterThan', 'lessThan', 'inRange', 'blank'], maxNumConditions: 1 };

export function toColDef(col, { canEdit, pk, mainGroup }) {
  const def = {
    colId: col.id,
    field: col.id,
    headerName: col.enumKey ? col.group : col.group === mainGroup || col.group === t('Calculations') || col.group === t('Custom fields') ? col.label : col.group + ' · ' + col.label,
    headerTooltip: col.group + ' › ' + col.label,
    cellDataType: false,
    // Rows still loading (infinite model stubs) have no data: never editable.
    editable: canEdit && col.editable ? (p) => p.data?.__id != null : false,
    sortable: true,
    resizable: true,
    context: { col },
    // Field ids contain dots: read flat keys, not nested paths.
    valueGetter: (p) => p.data?.[col.id],
    valueSetter: (p) => {
      p.data[col.id] = p.newValue;
      return true;
    },
  };
  switch (col.type) {
    case 'int':
    case 'float':
      def.filter = 'agNumberColumnFilter';
      def.filterParams = numberFilter;
      def.type = 'rightAligned';
      def.width = 120;
      if (col.type === 'float') def.valueFormatter = (p) => (p.value === null || p.value === undefined ? '' : num.format(p.value));
      def.cellEditor = 'agNumberCellEditor';
      def.valueParser = (p) => (p.newValue === '' || p.newValue === null ? null : Number(p.newValue));
      break;
    case 'date':
      def.filter = 'agDateColumnFilter';
      def.filterParams = dateFilter;
      def.valueFormatter = (p) => dt(p.value);
      def.width = 170;
      def.cellEditor = 'agDateStringCellEditor';
      break;
    case 'bool':
      def.filter = BoolFilter;
      def.cellRenderer = BoolCell;
      def.cellEditor = 'agCheckboxCellEditor';
      def.width = 110;
      def.cellClass = 'pv-center';
      break;
    case 'enum': {
      const options = col.options || [];
      def.context = { col, options, byValue: new Map(options.map((o) => [o.value, o])) };
      def.filter = EnumFilter;
      def.cellRenderer = EnumCell;
      def.cellEditor = 'agSelectCellEditor';
      def.cellEditorParams = { values: options.map((o) => o.value), formatValue: (v) => def.context.byValue.get(v)?.label ?? v };
      def.width = 170;
      break;
    }
    default:
      def.filter = 'agTextColumnFilter';
      def.filterParams = textFilter;
      def.width = 180;
  }
  if (col.id === pk) {
    def.cellRenderer = IdCell;
    def.pinned = 'left';
    def.width = 100;
  }
  return def;
}
