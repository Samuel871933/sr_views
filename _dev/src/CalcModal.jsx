import { useState } from 'react';
import { api, t } from './api.js';
import { Check, Field, Icon, Modal } from './ui.jsx';

// Mirrors SrViewsCalc::AGGS / build() type rules (the server re-validates everything).
const AGGS = { count: 'Count', count_distinct: 'Distinct count of', sum: 'Sum of', avg: 'Average of', min: 'Minimum of', max: 'Maximum of' };
const FIELD_TYPES = { count: [], count_distinct: ['id', 'int', 'float', 'text', 'date'], sum: ['int', 'float'], avg: ['int', 'float'], min: ['int', 'float', 'date'], max: ['int', 'float', 'date'] };
const empty = { label: '', source: '', agg: 'count', field: '', valid: false, days: '', states: [] };

export function describe(cfg, sources, states) {
  const src = sources.find((s) => s.key === cfg.source);
  if (!src) return t('Deleted source');
  const field = src.fields.find((f) => f.key === cfg.field);
  const what = cfg.agg === 'count' ? t('Count of "{name}"', { name: src.label }) : `${t(AGGS[cfg.agg])} ${field?.label ?? '?'} · ${src.label}`;
  const cond = [];
  if (cfg.valid) cond.push(t('valid orders'));
  if (cfg.states?.length) cond.push(t('status: {list}', { list: cfg.states.map((id) => states.find((s) => s.id === id)?.name ?? id).join(', ') }));
  if (cfg.days > 0) cond.push(t('last {n} days', { n: cfg.days }));
  return what + (cond.length ? ` (${cond.join(' ; ')})` : '');
}

export default function CalcModal({ entity, calcs, sources, states, onClose, onChanged, notify }) {
  const [f, setF] = useState({ ...empty, source: sources[0]?.key ?? '' });
  const [busy, setBusy] = useState(false);
  const src = sources.find((s) => s.key === f.source);
  const aggs = Object.keys(AGGS).filter((a) => a === 'count' || src?.fields.some((x) => FIELD_TYPES[a].includes(x.type)));
  const fields = src?.fields.filter((x) => FIELD_TYPES[f.agg].includes(x.type)) ?? [];
  const set = (patch) => setF((x) => {
    const n = { ...x, ...patch };
    const s = sources.find((y) => y.key === n.source);
    // Keep the form consistent when the source or the calculation changes.
    if (!(n.agg === 'count' || s?.fields.some((y) => FIELD_TYPES[n.agg].includes(y.type)))) n.agg = 'count';
    const ok = s?.fields.filter((y) => FIELD_TYPES[n.agg].includes(y.type)) ?? [];
    if (!ok.some((y) => y.key === n.field)) n.field = ok[0]?.key ?? '';
    if (!s?.valid) n.valid = false;
    if (!s?.state) n.states = [];
    if (!s?.date) n.days = '';
    return n;
  });
  const config = { source: f.source, agg: f.agg, field: f.agg === 'count' ? '' : f.field, valid: f.valid, states: f.states, days: Number(f.days) || 0 };
  const sentence = describe(config, sources, states);

  const create = async (e) => {
    e.preventDefault();
    setBusy(true);
    const label = f.label.trim() || sentence.slice(0, 128);
    try {
      const r = await api('createCalc', { entity, calc: { label, config } });
      notify(t('Column "{name}" created and added to the view', { name: label }));
      await onChanged(r.id);
      setF({ ...empty, source: f.source });
    } catch (err) {
      notify(err.message, 'error');
    }
    setBusy(false);
  };
  const remove = async (c) => {
    if (!window.confirm(t('Delete the column "{name}"?', { name: c.label }))) return;
    try {
      await api('deleteCalc', { entity, id: c.id });
      await onChanged(null);
      notify(t('Column deleted'));
    } catch (err) {
      notify(err.message, 'error');
    }
  };
  const toggleState = (id) => set({ states: f.states.includes(id) ? f.states.filter((x) => x !== id) : [...f.states, id] });

  return (
    <Modal title={t('Calculated columns')} onClose={onClose} wide>
      <div className="pv-fields-layout">
        <section>
          <h4>{t('Existing columns')}</h4>
          {calcs.length === 0 ? (
            <div className="pv-empty-box"><Icon n="functions" /> {t('No calculated column yet. Build one on the right: it will be sortable, filterable and exportable.')}</div>
          ) : (
            <ul className="pv-field-list">
              {calcs.map((c) => (
                <li key={c.id}>
                  <Icon n="functions" className="pv-field-ic" />
                  <div className="pv-grow">
                    <div className="pv-field-name">{c.label}</div>
                    <div className="pv-muted">{describe(c.config, sources, states)}</div>
                  </div>
                  <button className="pv-icon-btn danger" title={t('Delete')} onClick={() => remove(c)}><Icon n="delete_outline" /></button>
                </li>
              ))}
            </ul>
          )}
        </section>
        <form onSubmit={create} className="pv-form">
          <h4>{t('New column')}</h4>
          <Field label={t('Data')}>
            <select value={f.source} onChange={(e) => set({ source: e.target.value })}>
              {sources.map((s) => <option key={s.key} value={s.key}>{s.label}</option>)}
            </select>
          </Field>
          <div className="pv-row2">
            <Field label={t('Calculation')}>
              <select value={f.agg} onChange={(e) => set({ agg: e.target.value })}>
                {aggs.map((a) => <option key={a} value={a}>{t(AGGS[a])}</option>)}
              </select>
            </Field>
            {f.agg !== 'count' && (
              <Field label={t('Field')}>
                <select value={f.field} onChange={(e) => set({ field: e.target.value })}>
                  {fields.map((x) => <option key={x.key} value={x.key}>{x.label}</option>)}
                </select>
              </Field>
            )}
          </div>
          {(src?.valid || src?.date) && (
            <Field label={t('Conditions')}>
              {src.valid && (
                <div role="checkbox" aria-checked={f.valid} tabIndex={0} className="pv-opt pv-opt-plain" onClick={() => set({ valid: !f.valid })}
                  onKeyDown={(e) => e.key === ' ' && (e.preventDefault(), set({ valid: !f.valid }))}>
                  <Check on={f.valid} /> <span>{t('Valid orders only')} <span className="pv-muted">{t('(paid / shipped, like PrestaShop statistics)')}</span></span>
                </div>
              )}
              {src.date && (
                <label className="pv-inline">
                  {t('Over the last')} <input type="number" min="1" max="36500" value={f.days} onChange={(e) => set({ days: e.target.value })} placeholder={t('all')} /> {t('days')}
                </label>
              )}
            </Field>
          )}
          {src?.state && (
            <Field label={t('Statuses')} hint={t('None selected: all statuses.')}>
              <div className="pv-chips">
                {states.map((s) => (
                  <button type="button" key={s.id} className={'pv-chip pv-chip-btn' + (f.states.includes(s.id) ? ' on' : '')} style={f.states.includes(s.id) ? { background: s.color, borderColor: s.color } : null} onClick={() => toggleState(s.id)}>{s.name}</button>
                ))}
              </div>
            </Field>
          )}
          <Field label={t('Label')}><input value={f.label} maxLength={128} onChange={(e) => set({ label: e.target.value })} placeholder={sentence} /></Field>
          <div className="pv-note"><Icon n="functions" /> {sentence}</div>
          <div className="pv-form-actions">
            <button type="submit" className="pv-btn pv-btn-primary" disabled={busy || !f.source}><Icon n="add" /> {t('Create the column')}</button>
          </div>
        </form>
      </div>
    </Modal>
  );
}
