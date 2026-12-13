import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { AgGridReact } from 'ag-grid-react';
import { themeQuartz } from 'ag-grid-community';
import { AG_GRID_LOCALE_DE, AG_GRID_LOCALE_ES, AG_GRID_LOCALE_FR, AG_GRID_LOCALE_IT, AG_GRID_LOCALE_NL, AG_GRID_LOCALE_PL, AG_GRID_LOCALE_PT } from '@ag-grid-community/locale';
import { api, config, exportUrl, t } from './api.js';
import { toColDef } from './columns.jsx';
import ColumnPicker from './ColumnPicker.jsx';
import ViewMenu from './ViewMenu.jsx';
import { Icon } from './ui.jsx';
import FieldsModal from './FieldsModal.jsx';
import CalcModal from './CalcModal.jsx';
import { AddEntity, removeEntity } from './AddEntity.jsx';
import BulkModal from './BulkModal.jsx';

const theme = themeQuartz.withParams({
  accentColor: '#25b9d7',
  fontFamily: 'inherit',
  fontSize: 13,
  foregroundColor: '#363a41',
  headerTextColor: '#6c868e',
  headerFontSize: 12,
  headerFontWeight: 600,
  headerBackgroundColor: '#fafbfc',
  rowHeight: 42,
  headerHeight: 44,
  wrapperBorder: false,
  wrapperBorderRadius: 0,
  borderColor: '#e7ecee',
  rowBorder: { color: '#eef2f3' },
  columnBorder: false,
  headerColumnBorder: false,
  rowHoverColor: '#f5fbfd',
  selectedRowBackgroundColor: '#e8f7fa',
  cellHorizontalPaddingScale: 1.1,
  iconSize: 15,
  checkboxCheckedBackgroundColor: '#25b9d7',
  checkboxBorderRadius: 3,
});

// Grid texts in the employee's language (English is AG Grid's default).
const GRID_LOCALES = { de: AG_GRID_LOCALE_DE, es: AG_GRID_LOCALE_ES, fr: AG_GRID_LOCALE_FR, it: AG_GRID_LOCALE_IT, nl: AG_GRID_LOCALE_NL, pl: AG_GRID_LOCALE_PL, pt: AG_GRID_LOCALE_PT };
const gridLocale = GRID_LOCALES[(config.locale || '').slice(0, 2)];

const entityFromHash = () => {
  const h = location.hash.replace('#', '');
  return config.entities.some((e) => e.key === h) ? h : config.entities[0].key;
};

export default function App() {
  const [entity, setEntity] = useState(entityFromHash);
  const [schema, setSchema] = useState(null);
  const [selected, setSelected] = useState([]);
  const [viewId, setViewId] = useState(0);
  const [quick, setQuick] = useState('');
  const [stats, setStats] = useState({ count: null, ms: null, countMs: null });
  const [toast, setToast] = useState(null);
  const [modal, setModal] = useState(null);
  const [selection, setSelection] = useState([]);
  const [filterCount, setFilterCount] = useState(0);
  const gridRef = useRef();
  const countSeq = useRef(0);
  const state = useRef({}); // latest values read by the datasource
  state.current = { entity, selected, quick };

  const notify = useCallback((msg, kind = 'ok') => {
    setToast({ msg, kind });
    setTimeout(() => setToast(null), kind === 'error' ? 6000 : 2500);
  }, []);

  const loadSchema = useCallback(async (ent, keepView) => {
    const pre = config.preload?.schemas?.[ent];
    if (pre) delete config.preload.schemas[ent]; // only valid once: later loads must see new fields/views
    const s = pre || (await api('schema', { entity: ent }));
    setSchema(s);
    if (!keepView) {
      setSelected(s.default.filter((id) => s.columns.some((c) => c.id === id)));
      setViewId(0);
      setQuick('');
    }
    return s;
  }, []);

  useEffect(() => {
    const onHash = () => setEntity(entityFromHash());
    window.addEventListener('hashchange', onHash);
    return () => window.removeEventListener('hashchange', onHash);
  }, []);

  useEffect(() => {
    setSchema(null);
    countSeq.current++;
    setStats({ count: null, ms: null, countMs: null });
    setSelection([]);
    setFilterCount(0);
    if (location.hash !== '#' + entity) history.replaceState(null, '', '#' + entity);
    loadSchema(entity).catch((e) => notify(e.message, 'error'));
  }, [entity, loadSchema, notify]);

  const colsById = useMemo(() => new Map((schema?.columns || []).map((c) => [c.id, c])), [schema]);
  const pk = schema?.columns[0]?.id;
  const mainGroup = config.entities.find((e) => e.key === entity)?.label;
  const columnDefs = useMemo(
    () => selected.filter((id) => colsById.has(id)).map((id) => toColDef(colsById.get(id), { canEdit: config.canEdit, pk, mainGroup })),
    [selected, colsById, pk, mainGroup]
  );

  const request = (extra = {}) => {
    const api_ = gridRef.current?.api;
    return {
      entity: state.current.entity,
      columns: api_ ? api_.getColumnState().filter((c) => !c.hide).map((c) => c.colId) : state.current.selected,
      filterModel: api_?.getFilterModel() || {},
      sortModel: api_ ? api_.getColumnState().filter((c) => c.sort).sort((a, b) => a.sortIndex - b.sortIndex).map((c) => ({ colId: c.colId, sort: c.sort })) : [],
      quickSearch: state.current.quick,
      ...extra,
    };
  };

  const datasource = useMemo(
    () => ({
      getRows: async (p) => {
        const body = { ...request(), startRow: p.startRow, endRow: p.endRow, sortModel: p.sortModel, filterModel: p.filterModel, columns: state.current.selected };
        const pre = config.preload?.rows;
        if (p.startRow === 0) countSeq.current++;
        const isDefault = p.startRow === 0 && !state.current.quick && !p.sortModel.length && !Object.keys(p.filterModel || {}).length;
        if (pre && pre.entity === state.current.entity && isDefault) {
          config.preload.rows = null;
          setStats({ count: pre.count, ms: pre.ms ?? 0, countMs: 0 });
          p.successCallback(pre.rows, pre.lastRow);
          return;
        }
        try {
          if (p.startRow === 0) {
            const seq = ++countSeq.current; // a slower, older count must not overwrite a newer one
            setStats((s) => ({ ...s, count: null }));
            api('count', body).then((c) => seq === countSeq.current && setStats((s) => ({ ...s, count: c.count, countMs: c.ms }))).catch(() => {});
          }
          const r = await api('rows', body);
          setStats((s) => ({ ...s, ms: r.ms }));
          p.successCallback(r.rows, r.lastRow);
        } catch (e) {
          p.failCallback();
          notify(e.message, 'error');
        }
      },
    }),
    // eslint-disable-next-line react-hooks/exhaustive-deps
    [entity, schema]
  );

  // New columns need new data from the server.
  const selectedKey = selected.join('|');
  const prevKey = useRef('');
  useEffect(() => {
    // Skip the initial column set (the grid loads it itself); refetch only when the user changes columns.
    if (prevKey.current && selectedKey) gridRef.current?.api?.purgeInfiniteCache();
    prevKey.current = selectedKey;
  }, [selectedKey]);
  useEffect(() => { prevKey.current = ''; }, [entity]);

  // Only on a real search change: a reload on mount would drop the preloaded rows and any early row selection.
  const prevQuick = useRef(quick);
  useEffect(() => {
    if (prevQuick.current === quick) return;
    prevQuick.current = quick;
    const t = setTimeout(() => gridRef.current?.api?.purgeInfiniteCache(), 350);
    return () => clearTimeout(t);
  }, [quick]);

  const onCellValueChanged = useCallback(async (e) => {
    if (e.source === 'revert') return;
    try {
      await api('save', { entity: state.current.entity, id: e.data.__id, col: e.colDef.colId, value: e.newValue });
      notify(t('Saved'));
    } catch (err) {
      e.node.setDataValue(e.colDef.colId, e.oldValue, 'revert');
      notify(err.message, 'error');
    }
  }, [notify]);

  // ---- views ----
  const views = schema?.views || [];
  const currentView = views.find((v) => v.id_view === viewId);
  const applyView = (id) => {
    setViewId(id);
    const v = views.find((x) => x.id_view === id);
    const g = gridRef.current.api;
    if (!v) {
      setSelected(schema.default);
      setQuick('');
      g.setFilterModel(null);
      g.applyColumnState({ defaultState: { sort: null } });
      return;
    }
    const cfg = v.config;
    setSelected((cfg.columns || []).filter((id) => colsById.has(id)));
    setQuick(cfg.quickSearch || '');
    // Let React push the new columns before restoring their state.
    setTimeout(() => {
      if (cfg.columnState) g.applyColumnState({ state: cfg.columnState, applyOrder: true });
      g.setFilterModel(cfg.filterModel || null);
    }, 0);
  };
  const viewConfig = () => {
    const g = gridRef.current.api;
    const st = g.getColumnState().filter((c) => !c.hide);
    return { columns: st.map((c) => c.colId), columnState: st, filterModel: g.getFilterModel(), quickSearch: quick };
  };
  const saveView = async (asNew) => {
    let name = currentView?.name;
    let shared = currentView?.shared;
    if (asNew || !currentView?.mine) {
      name = window.prompt(t('View name'), currentView ? t('{name} (copy)', { name: currentView.name }) : '');
      if (!name) return;
      shared = window.confirm(t('Share this view with the other employees?'));
    }
    try {
      const r = await api('saveView', { entity, id: asNew || !currentView?.mine ? 0 : viewId, name, shared, config: viewConfig() });
      setSchema((s) => ({ ...s, views: r.views }));
      setViewId(r.id);
      notify(t('View saved'));
    } catch (e) {
      notify(e.message, 'error');
    }
  };
  const deleteView = async () => {
    if (!currentView || !window.confirm(t('Delete the view "{name}"?', { name: currentView.name }))) return;
    try {
      const r = await api('deleteView', { id: viewId });
      setSchema((s) => ({ ...s, views: r.views }));
      applyView(0);
    } catch (e) {
      notify(e.message, 'error');
    }
  };

  const doExport = () => window.open(exportUrl(request()), '_blank');

  // ---- bulk actions ----
  const editableCols = (schema?.columns || []).filter((c) => c.editable);
  const activeCol = editableCols.find((c) => c.id === 'main.active' && c.type === 'bool');
  const bulkDone = () => { gridRef.current.api.deselectAll(); gridRef.current.api.purgeInfiniteCache(); };
  const bulkReport = (r, msg) => notify(msg.replace('{n}', r.done) + (r.errors.length ? ' — ' + t('{n} error(s): {first}').replace('{n}', r.errors.length).replace('{first}', r.errors[0]) : ''), r.errors.length ? 'error' : 'ok');
  const bulkSetActive = async (on) => {
    try {
      bulkReport(await api('bulk', { entity, ids: selection, col: activeCol.id, value: on }), on ? t('{n} row(s) enabled') : t('{n} row(s) disabled'));
      bulkDone();
    } catch (e) { notify(e.message, 'error'); }
  };
  const bulkDelete = async () => {
    if (!window.confirm(t('Permanently delete {n} row(s)? This cannot be undone.', { n: selection.length }))) return;
    try {
      bulkReport(await api('bulkDelete', { entity, ids: selection }), t('{n} row(s) deleted'));
      bulkDone();
    } catch (e) { notify(e.message, 'error'); }
  };

  const entityLabel = (config.entities.find((e) => e.key === entity)?.label || '').toLowerCase();
  const clearFilters = () => { gridRef.current.api.setFilterModel(null); setQuick(''); };

  return (
    <div className="pv-app">
      <div className="pv-card">
        <div className="pv-head">
          <div className="pv-tabs-wrap">
            <nav className="pv-tabs" role="tablist">
              {config.entities.map((e) => (
                <button key={e.key} role="tab" aria-selected={e.key === entity} className={e.key === entity ? 'active' : ''} onClick={() => setEntity(e.key)}>
                  {e.label}
                  {e.auto && config.canManageFields && (
                    <span className="pv-tab-x" role="button" title={t('Remove this tab')} onClick={(ev) => { ev.stopPropagation(); removeEntity(e, notify); }}><Icon n="close" /></span>
                  )}
                </button>
              ))}
            </nav>
            {config.canManageFields && <AddEntity notify={notify} />}
          </div>
          <div className="pv-stats" aria-live="polite">
            {stats.count === null ? <span className="pv-skel" /> : <strong>{stats.count.toLocaleString(config.locale)}</strong>}
            <span> {entityLabel}</span>
            {stats.ms !== null && <span className="pv-muted" title={t('SQL query time')}> · {stats.ms} ms</span>}
          </div>
        </div>
        {!schema ? (
          <div className="pv-loading"><span className="pv-spinner" /> {t('Loading…')}</div>
        ) : (
          <>
            <div className="pv-toolbar">
              <ViewMenu views={views} viewId={viewId} onApply={applyView} onSave={(asNew) => saveView(asNew)} onDelete={deleteView} />
              <div className="pv-input-icon pv-search-wrap">
                <Icon n="search" />
                <input className="pv-search" placeholder={t('Search {entity}…', { entity: entityLabel })} value={quick} onChange={(e) => setQuick(e.target.value)} />
                {quick && <button className="pv-icon-btn pv-clear" onClick={() => setQuick('')} aria-label={t('Clear')}><Icon n="close" /></button>}
              </div>
              {(filterCount > 0 || quick) && (
                <button className="pv-btn pv-btn-ghost pv-filters-on" onClick={clearFilters}>
                  <Icon n="filter_alt_off" /> {t('Clear filters')}{filterCount > 0 && <span className="pv-pill">{filterCount}</span>}
                </button>
              )}
              <span className="pv-grow" />
              <ColumnPicker columns={schema.columns} selected={selected} defaults={schema.default} onChange={setSelected} />
              {config.canManageFields && (
                <>
                  <button className="pv-btn" onClick={() => setModal('calcs')}><Icon n="functions" /> {t('Calculated columns')}</button>
                  <button className="pv-btn" onClick={() => setModal('fields')}><Icon n="playlist_add" /> {t('Custom fields')}</button>
                </>
              )}
              <button className="pv-btn" onClick={doExport} title={t('Export the filtered view as CSV')}><Icon n="file_download" /> {t('Export')}</button>
            </div>
            {selection.length > 0 && (
              <div className="pv-bulkbar">
                <Icon n="check_box" />
                <strong>{(selection.length > 1 ? t('{n} rows selected') : t('{n} row selected')).replace('{n}', selection.length)}</strong>
                {config.canEdit && activeCol && (
                  <>
                    <button className="pv-btn" onClick={() => bulkSetActive(true)}><Icon n="check" /> {t('Enable')}</button>
                    <button className="pv-btn" onClick={() => bulkSetActive(false)}><Icon n="clear" /> {t('Disable')}</button>
                  </>
                )}
                {config.canEdit && editableCols.length > 0 && <button className="pv-btn pv-btn-primary" onClick={() => setModal('bulk')}><Icon n="edit" /> {t('Edit selection')}</button>}
                {config.canDelete && schema.canDelete && <button className="pv-btn pv-btn-danger" onClick={bulkDelete}><Icon n="delete" /> {t('Delete')}</button>}
                <button className="pv-link" onClick={() => gridRef.current.api.deselectAll()}>{t('Deselect')}</button>
              </div>
            )}
            <div className="pv-grid">
              <AgGridReact
                key={entity}
                ref={gridRef}
                theme={theme}
                localeText={gridLocale}
                columnDefs={columnDefs}
                defaultColDef={{ minWidth: 90, filter: true, floatingFilter: false }}
                rowModelType="infinite"
                datasource={datasource}
                cacheBlockSize={100}
                maxBlocksInCache={30}
                getRowId={(p) => String(p.data.__id)}
                rowSelection={{ mode: 'multiRow', headerCheckbox: false }}
                selectionColumnDef={{ pinned: 'left', width: 48, maxWidth: 48, resizable: false, suppressHeaderMenuButton: true }}
                onSelectionChanged={(e) => setSelection(e.api.getSelectedNodes().map((n) => n.data.__id))}
                onFilterChanged={(e) => setFilterCount(Object.keys(e.api.getFilterModel() || {}).length)}
                onCellValueChanged={onCellValueChanged}
                context={{ entity }}
                stopEditingWhenCellsLoseFocus
                maintainColumnOrder
                tooltipShowDelay={400}
                enableFilterHandlers={false}
                overlayNoRowsTemplate={'<span class="pv-empty">' + t('No results for these filters.') + '</span>'}
              />
            </div>
          </>
        )}
      </div>
      {modal === 'fields' && (
        <FieldsModal
          entity={entity}
          fields={schema.fields}
          onClose={() => setModal(null)}
          onChanged={async (added) => {
            const s = await loadSchema(entity, true);
            if (added) setSelected((sel) => [...sel, 'extra.f_' + added]);
            else setSelected((sel) => sel.filter((id) => s.columns.some((c) => c.id === id)));
          }}
          notify={notify}
        />
      )}
      {modal === 'calcs' && (
        <CalcModal
          entity={entity}
          calcs={schema.calcs}
          sources={schema.calcSources}
          states={schema.orderStates}
          onClose={() => setModal(null)}
          onChanged={async (added) => {
            const s = await loadSchema(entity, true);
            if (added) setSelected((sel) => [...sel, 'calc.u' + added]);
            else setSelected((sel) => sel.filter((id) => s.columns.some((c) => c.id === id)));
          }}
          notify={notify}
        />
      )}
      {modal === 'bulk' && (
        <BulkModal
          entity={entity}
          ids={selection}
          columns={editableCols}
          onClose={() => setModal(null)}
          onDone={bulkDone}
          notify={notify}
        />
      )}
      {toast && (
        <div className={'pv-toast ' + toast.kind} role="status">
          <Icon n={toast.kind === 'error' ? 'error_outline' : 'check_circle'} /> {toast.msg}
        </div>
      )}
    </div>
  );
}
