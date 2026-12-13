import { useState } from 'react';
import { api, t } from './api.js';
import { Check, Field, Icon, Modal } from './ui.jsx';

const TYPES = { text: 'Short text', longtext: 'Long text', int: 'Whole number', float: 'Decimal number', bool: 'Yes / No', date: 'Date', select: 'Choice list' };
const ICONS = { text: 'short_text', longtext: 'notes', int: 'pin', float: 'functions', bool: 'toggle_on', date: 'event', select: 'list' };
const slug = (s) => s.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().replace(/[^a-z0-9]+/g, '_').replace(/^_+|_+$/g, '').replace(/^[^a-z]+/, '').slice(0, 40);
const empty = { label: '', code: '', type: 'text', options: '', filterable: true };

export default function FieldsModal({ entity, fields, onClose, onChanged, notify }) {
  const [f, setF] = useState(empty);
  const [busy, setBusy] = useState(false);
  const set = (k, v) => setF((x) => ({ ...x, [k]: v, ...(k === 'label' && (!x.code || x.code === slug(x.label)) ? { code: slug(v) } : {}) }));
  const create = async (e) => {
    e.preventDefault();
    setBusy(true);
    try {
      await api('createField', { entity, field: { ...f, options: f.options.split('\n').map((s) => s.trim()).filter(Boolean) } });
      notify(t('Field "{name}" created and added to the columns', { name: f.label }));
      await onChanged(f.code);
      setF(empty);
    } catch (err) {
      notify(err.message, 'error');
    }
    setBusy(false);
  };
  const remove = async (code, label) => {
    if (!window.confirm(t('Delete the field "{name}" and all its values?', { name: label }))) return;
    try {
      await api('deleteField', { entity, code });
      await onChanged(null);
      notify(t('Field deleted'));
    } catch (err) {
      notify(err.message, 'error');
    }
  };
  return (
    <Modal title={t('Custom fields')} onClose={onClose} wide>
      <div className="pv-fields-layout">
        <section>
          <h4>{t('Existing fields')}</h4>
          {fields.length === 0 ? (
            <div className="pv-empty-box"><Icon n="playlist_add" /> {t('No field yet. Create one on the right.')}</div>
          ) : (
            <ul className="pv-field-list">
              {fields.map((x) => (
                <li key={x.code}>
                  <Icon n={ICONS[x.long ? 'longtext' : x.type]} className="pv-field-ic" />
                  <div className="pv-grow">
                    <div className="pv-field-name">{x.label}</div>
                    <div className="pv-muted">
                      {t(TYPES[x.long ? 'longtext' : x.type])} · <code>{x.code}</code>{x.filterable ? ' · ' + t('indexed') : ''}
                      {x.type === 'select' ? <div className="pv-chips">{x.options.map((o) => <span key={o} className="pv-chip">{o}</span>)}</div> : null}
                    </div>
                  </div>
                  <button className="pv-icon-btn danger" title={t('Delete')} onClick={() => remove(x.code, x.label)}><Icon n="delete_outline" /></button>
                </li>
              ))}
            </ul>
          )}
        </section>
        <form onSubmit={create} className="pv-form">
          <h4>{t('New field')}</h4>
          <Field label={t('Label')}><input required value={f.label} onChange={(e) => set('label', e.target.value)} placeholder={t('e.g. Customer segment')} /></Field>
          <Field label={t('Technical code')} hint={t('Lowercase letters, digits and _; cannot be changed later.')}>
            <input required pattern="[a-z][a-z0-9_]{1,40}" value={f.code} onChange={(e) => set('code', e.target.value)} />
          </Field>
          <Field label={t('Type')}>
            <div className="pv-type-grid">
              {Object.entries(TYPES).map(([k, v]) => (
                <button type="button" key={k} className={f.type === k ? 'active' : ''} onClick={() => set('type', k)}><Icon n={ICONS[k]} />{t(v)}</button>
              ))}
            </div>
          </Field>
          {f.type === 'select' && (
            <Field label={t('Options')} hint={t('One option per line.')}><textarea rows={4} value={f.options} onChange={(e) => set('options', e.target.value)} placeholder={'VIP\nPro\nStandard'} /></Field>
          )}
          {f.type !== 'longtext' && (
            <div role="checkbox" aria-checked={f.filterable} tabIndex={0} className="pv-opt pv-opt-plain" onClick={() => set('filterable', !f.filterable)}
              onKeyDown={(e) => e.key === ' ' && (e.preventDefault(), set('filterable', !f.filterable))}>
              <Check on={f.filterable} /> <span>{t('Fast filtering and sorting')} <span className="pv-muted">{t('(adds an index)')}</span></span>
            </div>
          )}
          <div className="pv-form-actions">
            <button type="submit" className="pv-btn pv-btn-primary" disabled={busy}><Icon n="add" /> {t('Create the field')}</button>
          </div>
        </form>
      </div>
    </Modal>
  );
}
