import { Icon, usePopover } from './ui.jsx';
import { t } from './api.js';

export default function ViewMenu({ views, viewId, onApply, onSave, onDelete }) {
  const [open, setOpen, ref] = usePopover();
  const current = views.find((v) => v.id_view === viewId);
  const act = (fn) => () => { setOpen(false); fn(); };
  return (
    <div className="pv-pop-wrap" ref={ref}>
      <button className="pv-btn pv-view-btn" onClick={() => setOpen(!open)} aria-expanded={open}>
        <Icon n="bookmark_border" />
        <span className="pv-view-name">{current ? current.name : t('Default view')}</span>
        <Icon n="expand_more" className="pv-caret" />
      </button>
      {open && (
        <div className="pv-popover pv-menu">
          <div className="pv-menu-title">{t('Saved views')}</div>
          <button className={'pv-menu-item' + (!current ? ' active' : '')} onClick={act(() => onApply(0))}>
            <Icon n="view_list" /> {t('Default view')}
          </button>
          {views.map((v) => (
            <button key={v.id_view} className={'pv-menu-item' + (v.id_view === viewId ? ' active' : '')} onClick={act(() => onApply(v.id_view))}>
              <Icon n={v.shared ? 'group' : 'person'} />
              <span className="pv-grow">{v.name}</span>
              {!v.mine && <small className="pv-muted">{v.owner}</small>}
            </button>
          ))}
          <div className="pv-menu-sep" />
          {current?.mine && <button className="pv-menu-item" onClick={act(() => onSave(false))}><Icon n="save" /> {t('Save "{name}"', { name: current.name })}</button>}
          <button className="pv-menu-item" onClick={act(() => onSave(true))}><Icon n="add" /> {t('Save as new view…')}</button>
          {current?.mine && <button className="pv-menu-item danger" onClick={act(onDelete)}><Icon n="delete_outline" /> {t('Delete this view')}</button>}
        </div>
      )}
    </div>
  );
}
