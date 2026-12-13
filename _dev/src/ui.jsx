import { useEffect, useRef, useState } from 'react';
import { t } from './api.js';

// Material Icons font is shipped by the PrestaShop BO (1.7 → 9).
export const Icon = ({ n, className = '' }) => <i className={'material-icons pv-ic ' + className} aria-hidden="true">{n}</i>;

export function usePopover() {
  const [open, setOpen] = useState(false);
  const ref = useRef();
  useEffect(() => {
    if (!open) return;
    const close = (e) => ref.current && !ref.current.contains(e.target) && setOpen(false);
    const esc = (e) => e.key === 'Escape' && setOpen(false);
    document.addEventListener('mousedown', close);
    document.addEventListener('keydown', esc);
    return () => { document.removeEventListener('mousedown', close); document.removeEventListener('keydown', esc); };
  }, [open]);
  return [open, setOpen, ref];
}

export const Check = ({ on }) => <span className={'pv-check' + (on ? ' on' : '')}>{on && <Icon n="check" />}</span>;

export function Modal({ title, onClose, children, footer, wide }) {
  return (
    <div className="pv-modal-bg" onMouseDown={(e) => e.target === e.currentTarget && onClose()}>
      <div className={'pv-modal' + (wide ? ' wide' : '')} role="dialog" aria-label={title}>
        <div className="pv-modal-head">
          <h3>{title}</h3>
          <button type="button" className="pv-icon-btn" onClick={onClose} aria-label={t('Close')}><Icon n="close" /></button>
        </div>
        <div className="pv-modal-body">{children}</div>
        {footer && <div className="pv-modal-foot">{footer}</div>}
      </div>
    </div>
  );
}

export const Field = ({ label, hint, children }) => (
  <div className="pv-field">
    <span className="pv-field-label">{label}</span>
    {children}
    {hint && <span className="pv-hint">{hint}</span>}
  </div>
);
