import { useState } from 'react';
import { api, t } from './api.js';
import { Field, Icon, Modal } from './ui.jsx';

export default function BulkModal({ entity, ids, columns, onClose, onDone, notify }) {
  const [colId, setColId] = useState(columns[0]?.id || '');
  const [value, setValue] = useState('');
  const [busy, setBusy] = useState(false);
  const col = columns.find((c) => c.id === colId);
  const run = async () => {
    setBusy(true);
    try {
      const v = col.type === 'bool' ? (value || '1') === '1' : col.type === 'enum' && typeof col.options?.[0]?.value === 'number' ? Number(value) : value;
      const r = await api('bulk', { entity, ids, col: colId, value: v });
      notify(t('{n} row(s) updated').replace('{n}', r.done) + (r.errors.length ? ' — ' + t('{n} error(s): {first}').replace('{n}', r.errors.length).replace('{first}', r.errors[0]) : ''), r.errors.length ? 'error' : 'ok');
      onDone();
      onClose();
    } catch (err) {
      notify(err.message, 'error');
    }
    setBusy(false);
  };
  const groups = [...new Set(columns.map((c) => c.group))];
  return (
    <Modal
      title={(ids.length > 1 ? t('Edit {n} rows') : t('Edit {n} row')).replace('{n}', ids.length)}
      onClose={onClose}
      footer={<>
        <button className="pv-btn" onClick={onClose}>{t('Cancel')}</button>
        <button className="pv-btn pv-btn-primary" disabled={busy || !col || (col.type === 'enum' && value === '')} onClick={run}><Icon n="done" /> {t('Apply')}</button>
      </>}
    >
      <div className="pv-form">
        <Field label={t('Column to edit')}>
          <select value={colId} onChange={(e) => { setColId(e.target.value); setValue(''); }}>
            {groups.map((g) => (
              <optgroup key={g} label={g}>
                {columns.filter((c) => c.group === g).map((c) => <option key={c.id} value={c.id}>{c.label}</option>)}
              </optgroup>
            ))}
          </select>
        </Field>
        <Field label={t('New value')}>
          {col?.type === 'enum' ? (
            <select value={value} onChange={(e) => setValue(e.target.value)}>
              <option value="">{t('Choose…')}</option>
              {col.options.map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}
            </select>
          ) : col?.type === 'bool' ? (
            <button type="button" role="switch" aria-checked={(value || '1') === '1'} className="pv-switch" onClick={() => setValue((value || '1') === '1' ? '0' : '1')}>
              <span className="pv-switch-track" />{t((value || '1') === '1' ? 'Yes' : 'No')}
            </button>
          ) : (
            <input type={col?.type === 'date' ? 'date' : col?.type === 'int' || col?.type === 'float' ? 'number' : 'text'} step="any" value={value} onChange={(e) => setValue(e.target.value)} />
          )}
        </Field>
        {entity === 'order' && colId === 'state_l.name' && (
          <div className="pv-note"><Icon n="info" /> {t('The status goes through the PrestaShop history: customer emails and modules are triggered as on the order page.')}</div>
        )}
      </div>
    </Modal>
  );
}
