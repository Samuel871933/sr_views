import { useState } from 'react';
import { api, config, t } from './api.js';
import { Icon, usePopover } from './ui.jsx';

const go = (key) => {
  // Full reload: the tab list and the new schema come from the server.
  location.hash = key;
  location.reload();
};

// "+" tab: pick any PrestaShop entity discovered on this shop and open a (read-only) view on it.
export function AddEntity({ notify }) {
  const [open, setOpen, ref] = usePopover();
  const [list, setList] = useState(null);
  const [q, setQ] = useState('');
  const toggle = async () => {
    setOpen(!open);
    if (!list) {
      try {
        setList((await api('availableEntities', {})).entities);
      } catch (e) {
        notify(e.message, 'error');
      }
    }
  };
  const add = async (e) => {
    try {
      await api('addEntity', { entity: e.key });
      go(e.key);
    } catch (err) {
      notify(err.message, 'error');
    }
  };
  const needle = q.trim().toLowerCase();
  const shown = (list || []).filter((e) => !needle || (e.label + ' ' + e.table + ' ' + e.class).toLowerCase().includes(needle));
  return (
    <div className="pv-pop-wrap" ref={ref}>
      <button className="pv-tab-add" onClick={toggle} title={t('Add a view on another entity')} aria-expanded={open}><Icon n="add" /></button>
      {open && (
        <div className="pv-popover pv-entity-pop">
          <div className="pv-input-icon">
            <Icon n="search" />
            <input autoFocus value={q} onChange={(e) => setQ(e.target.value)} placeholder={t('Stock movements, addresses, attributes…')} />
          </div>
          <div className="pv-picker-meta"><span>{list ? t('{n} entities available', { n: shown.length }) : t('Loading…')}</span><span>{t('read-only')}</span></div>
          <div className="pv-picker-list">
            {shown.map((e) => (
              <button key={e.key} className="pv-opt pv-entity-opt" onClick={() => add(e)}>
                <span className="pv-opt-label">{e.label}</span>
                <span className="pv-type">{t('{n} rows', { n: e.rows.toLocaleString(config.locale) })}</span>
              </button>
            ))}
            {list && !shown.length && <div className="pv-empty">{t('No matching entity.')}</div>}
          </div>
        </div>
      )}
    </div>
  );
}

export async function removeEntity(e, notify) {
  if (!window.confirm(t('Remove the "{name}" tab? Saved views and calculated columns are kept if you add it again.', { name: e.label }))) return;
  try {
    await api('removeEntity', { entity: e.key });
    go(config.entities[0].key);
  } catch (err) {
    notify(err.message, 'error');
  }
}
