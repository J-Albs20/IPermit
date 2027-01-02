import { Eye as PwEye, EyeOff as PwEyeOff } from 'lucide-react';
import { createContext, useCallback, useContext, useEffect, useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import { CheckCircle2, ChevronDown, ChevronLeft, ChevronRight, Loader2, MoreVertical, X, XCircle } from 'lucide-react';
import { CLASSIFICATION_LABEL } from '../lib/format';
import { ScaleMini } from './StandardScale';

const cx = (...c) => c.filter(Boolean).join(' ');

/* ------------------------------ Buttons ------------------------------ */

// One button for the whole app. variant: primary | secondary | danger | ghost. size: sm | md | lg.
const BTN = {
  primary: 'bg-brand text-white shadow-[inset_0_1px_0_rgba(255,255,255,0.16),0_1px_2px_rgba(8,76,97,0.35)] hover:bg-brand-dark active:bg-brand-dark disabled:bg-brand/40 disabled:shadow-none',
  secondary: 'border border-line bg-card text-ink shadow-[0_1px_1px_rgba(16,33,46,0.06)] hover:border-ink/35 hover:bg-bg active:bg-line/40 disabled:border-line disabled:bg-bg disabled:text-muted/70 disabled:shadow-none',
  danger: 'border border-red bg-red text-white hover:opacity-90 disabled:opacity-50',
  ghost: 'text-brand hover:bg-brand-light active:bg-brand-light disabled:text-muted/60 disabled:hover:bg-transparent',
};
const SIZES = {
  sm: { box: 'min-h-8 px-3 text-[13px]', square: 'h-8 w-8', icon: 14 },
  md: { box: 'min-h-10 px-4 text-[14px]', square: 'h-10 w-10', icon: 16 },
  lg: { box: 'min-h-11 px-5 text-[15px]', square: 'h-11 w-11', icon: 18 },
};

/**
 * icon / iconRight: a lucide icon before / after the label. loading: shows a spinner and blocks clicks.
 * With no label the button is a square icon button (give it an aria-label). fullWidth: stretches to its container.
 */
export function Button({ variant = 'primary', size = 'md', icon: Icon, iconRight: IconRight, loading, fullWidth, className, children, ...rest }) {
  const sz = SIZES[size] || SIZES.md;
  const iconOnly = children == null || children === false;
  return (
    <button
      type="button"
      {...rest}
      disabled={rest.disabled || loading}
      aria-busy={loading || undefined}
      className={cx(
        'inline-flex select-none items-center justify-center gap-2 whitespace-nowrap rounded-md font-semibold tracking-[0.01em] transition-[background-color,border-color,color,box-shadow,transform] duration-150',
        'focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand active:translate-y-px disabled:cursor-not-allowed disabled:active:translate-y-0',
        iconOnly ? sz.square : sz.box,
        fullWidth && 'w-full',
        BTN[variant],
        className
      )}
    >
      {loading ? <Loader2 size={sz.icon} className="animate-spin" /> : Icon ? <Icon size={sz.icon} /> : null}
      {children}
      {IconRight && !loading ? <IconRight size={sz.icon} /> : null}
    </button>
  );
}

/* ------------------------------ Form fields ------------------------------ */

const INPUT =
  'w-full rounded-md border border-line bg-field px-3 py-2 text-[14.5px] text-ink placeholder:text-muted/70 hover:border-ink/30 focus:border-brand disabled:border-transparent disabled:bg-bg disabled:text-ink/80';

export function Field({ label, error, hint, required, className, children }) {
  return (
    <label className={cx('field block', className)} data-invalid={error ? '' : undefined}>
      <span className="field-label mb-1 block text-[13.5px] font-medium text-ink">
        {label}
        {required && <span className="text-red"> *</span>}
      </span>
      <div className="field-body">
        {children}
        {hint && !error && <span className="mt-1 block text-[12.5px] text-muted">{hint}</span>}
        {error && <span className="mt-1 block text-[12.5px] font-medium text-red">{error}</span>}
      </div>
    </label>
  );
}

const fieldCls = (className) => cx(/\bw-/.test(className || '') ? INPUT.replace('w-full ', '') : INPUT, className);
export const Input = ({ className, type, ...p }) => {
  const [shown, setShown] = useState(false);
  if (type !== 'password') return <input type={type} {...p} className={fieldCls(className)} />;
  return (
    <span className="relative block w-full">
      <input {...p} type={shown ? 'text' : 'password'} className={fieldCls(cx('pr-10', className))} />
      <button type="button" onClick={() => setShown((v) => !v)} aria-label={shown ? 'Hide password' : 'Show password'} aria-pressed={shown}
        className="absolute inset-y-0 right-0 flex items-center px-3 text-muted hover:text-ink">
        {shown ? <PwEyeOff size={16} /> : <PwEye size={16} />}
      </button>
    </span>
  );
};
export const Textarea = ({ className, rows = 3, ...p }) => <textarea rows={rows} {...p} className={fieldCls(cx('resize-y', className))} />;
export const Select = ({ className, children, ...p }) => (
  <select {...p} className={fieldCls(className)}>
    {children}
  </select>
);

/* ------------------------------ Layout ------------------------------ */

export function Card({ title, actions, className, bodyClass, children }) {
  // A titled sheet: the title sits above the sheet, tables run edge to edge (ledger), forms get padding.
  const flush = bodyClass?.includes('p-0');
  return (
    <section className={className}>
      {(title || actions) && (
        <header className="mb-2.5 flex flex-wrap items-end justify-between gap-3">
          <h2 className="text-[18px] text-ink">{title}</h2>
          {actions}
        </header>
      )}
      <div className={cx('rounded-md border border-line bg-card', flush ? 'ledger overflow-x-auto' : 'p-5', bodyClass)}>{children}</div>
    </section>
  );
}

export function PageHeader({ title, subtitle, actions }) {
  return (
    <div className="mb-6 flex flex-wrap items-end justify-between gap-x-6 gap-y-3">
      <div className="min-w-0">
        <h1 className="text-[30px] text-ink">{title}</h1>
        {subtitle && <p className="mt-1 max-w-[62ch] text-[14.5px] text-muted">{subtitle}</p>}
      </div>
      {actions && <div className="flex flex-wrap items-center gap-2">{actions}</div>}
    </div>
  );
}

export function Stat({ label, value, sub, color }) {
  return (
    <div className="border-l-2 border-line pl-3">
      <p className="text-[13px] text-muted">{label}</p>
      <p className="font-display text-[28px] font-semibold leading-tight" style={{ color: color || '#10212E' }}>{value}</p>
      {sub && <p className="text-[12.5px] text-muted">{sub}</p>}
    </div>
  );
}

export const Empty = ({ children }) => <div className="px-4 py-10 text-center text-[14px] text-muted">{children}</div>;

/* ------------------------------ Badges ------------------------------ */

const STAMP = {
  Active: 'border-green text-green',
  Expiring: 'border-yellow text-yellow',
  Expired: 'border-red text-red',
};

/** Permit status as an ink stamp: a ruled outline in the status color. */
export function StatusBadge({ status }) {
  if (!status) return <span className="text-muted">—</span>;
  return <span className={cx('inline-block rounded-sm border-[1.5px] px-2 py-px text-[12.5px] font-semibold', STAMP[status] || 'border-line text-muted')}>{status}</span>;
}

export function ClassBadge({ value }) {
  return <span className={cx('inline-block rounded-sm px-2 py-px text-[12.5px] font-medium', value === 'food' ? 'bg-brand-light text-brand-dark' : 'bg-mint text-mint-text')}>{CLASSIFICATION_LABEL[value] || '—'}</span>;
}

export function StandardBadge({ standard, rating, compact }) {
  if (!standard) return <span className="text-muted">Not rated</span>;
  return <ScaleMini rating={rating} standard={standard} compact={compact} />;
}

/* ------------------------------ Modal ------------------------------ */

export function Modal({ title, onClose, children, footer, wide }) {
  useEffect(() => {
    const onKey = (e) => e.key === 'Escape' && onClose();
    window.addEventListener('keydown', onKey);
    return () => window.removeEventListener('keydown', onKey);
  }, [onClose]);

  return (
    <div className="fixed inset-0 z-[200] flex items-start justify-center overflow-y-auto bg-pine/50 p-4 sm:p-8" onMouseDown={(e) => e.target === e.currentTarget && onClose()}>
      <div role="dialog" aria-modal="true" aria-label={title} className={cx('w-full rounded-lg bg-card shadow-xl', wide ? 'max-w-3xl' : 'max-w-lg')}>
        <header className="flex items-center justify-between border-b border-line px-5 py-3.5">
          <h2 className="text-[18px]">{title}</h2>
          <button type="button" onClick={onClose} aria-label="Close" className="rounded-md p-1.5 text-muted transition-colors hover:bg-bg hover:text-ink">
            <X size={18} />
          </button>
        </header>
        <div className="p-5">{children}</div>
        {footer && <footer className="flex justify-end gap-2 border-t border-line px-5 py-3.5">{footer}</footer>}
      </div>
    </div>
  );
}

export function Confirm({ title, message, confirmLabel = 'Delete', onConfirm, onClose }) {
  const [busy, setBusy] = useState(false);
  const [typed, setTyped] = useState('');
  const needsTyping = /delete|remove/i.test(confirmLabel);
  return (
    <Modal
      title={title}
      onClose={onClose}
      footer={
        <>
          <Button variant="secondary" onClick={onClose}>
            Cancel
          </Button>
          <Button
            variant="danger"
            loading={busy}
            disabled={busy || (needsTyping && typed.trim() !== 'DELETE')}
            onClick={async () => {
              setBusy(true);
              try {
                await onConfirm();
              } finally {
                setBusy(false);
              }
            }}
          >
            {confirmLabel}
          </Button>
        </>
      }
    >
      <p className="text-[14px] text-ink">{message}</p>
      {needsTyping && (
        <>
          <p className="mb-1 mt-3 text-[13px]">Type <b>DELETE</b> to confirm.</p>
          <input value={typed} onChange={(e) => setTyped(e.target.value)} placeholder="DELETE" aria-label="Type DELETE to confirm" autoComplete="off"
            className="w-full rounded-md border border-line bg-card px-3 py-2 text-[14px] text-ink" />
        </>
      )}
    </Modal>
  );
}

/* ------------------------------ Dropdown menu ------------------------------ */

/** A button that opens a small menu. items: [{ label, onClick, disabled }] */
export function Menu({ label, icon: Icon, items, align = 'right', variant = 'secondary', size = 'sm', disabled }) {
  const [open, setOpen] = useState(false);
  const ref = useRef(null);

  useEffect(() => {
    if (!open) return undefined;
    const close = (e) => !ref.current?.contains(e.target) && setOpen(false);
    document.addEventListener('mousedown', close);
    return () => document.removeEventListener('mousedown', close);
  }, [open]);

  return (
    <div ref={ref} className="relative inline-block">
      <Button variant={variant} size={size} icon={Icon} iconRight={ChevronDown} disabled={disabled} onClick={() => setOpen((v) => !v)} aria-haspopup="menu" aria-expanded={open}>
        {label}
      </Button>
      {open && (
        <div role="menu" className={cx('absolute z-30 mt-1.5 min-w-[200px] rounded-lg border border-line bg-card p-1 shadow-lg', align === 'right' ? 'right-0' : 'left-0')}>
          {items.map((it) => (
            <button
              key={it.label}
              type="button"
              role="menuitem"
              disabled={it.disabled}
              onClick={() => {
                setOpen(false);
                it.onClick();
              }}
              className="block w-full rounded-md px-3 py-2 text-left text-[13.5px] text-ink hover:bg-brand-light focus:bg-brand-light focus:outline-none disabled:text-muted disabled:hover:bg-transparent"
            >
              {it.label}
            </button>
          ))}
        </div>
      )}
    </div>
  );
}

/* ------------------------------ Pagination ------------------------------ */

export function Pagination({ page, onPage }) {
  if (!page || page.last_page <= 1) return null;
  return (
    <div className="flex items-center justify-between border-t border-line px-4 py-3 text-[13px] text-muted">
      <span>
        {page.from}–{page.to} of {page.total}
      </span>
      <div className="flex items-center gap-1">
        <Button variant="secondary" size="sm" icon={ChevronLeft} disabled={page.current_page <= 1} onClick={() => onPage(page.current_page - 1)} aria-label="Previous page" />
        <span className="px-2">
          Page {page.current_page} of {page.last_page}
        </span>
        <Button variant="secondary" size="sm" icon={ChevronRight} disabled={page.current_page >= page.last_page} onClick={() => onPage(page.current_page + 1)} aria-label="Next page" />
      </div>
    </div>
  );
}

/* ------------------------------ Toast ------------------------------ */

const ToastContext = createContext(() => {});

export function ToastProvider({ children }) {
  const [toasts, setToasts] = useState([]);
  const push = useCallback((message, kind = 'success') => {
    const id = Math.random().toString(36).slice(2);
    setToasts((t) => [...t, { id, message, kind }]);
    setTimeout(() => setToasts((t) => t.filter((x) => x.id !== id)), 5000);
  }, []);

  return (
    <ToastContext.Provider value={push}>
      {children}
      <div className="fixed bottom-4 right-4 z-[300] flex w-[min(92vw,380px)] flex-col gap-2" role="status" aria-live="polite">
        {toasts.map((t) => (
          <div key={t.id} className={cx('flex items-start gap-2.5 rounded-md border bg-card px-3.5 py-3 text-[13.5px] shadow-lg', t.kind === 'error' ? 'border-red/40' : 'border-green/40')}>
            {t.kind === 'error' ? <XCircle size={18} className="mt-0.5 shrink-0 text-red" /> : <CheckCircle2 size={18} className="mt-0.5 shrink-0 text-green" />}
            <span>{t.message}</span>
          </div>
        ))}
      </div>
    </ToastContext.Provider>
  );
}

export const useToast = () => useContext(ToastContext);

/* ------------------------------ Simple table helpers ------------------------------ */

export const Th = ({ children, className }) => <th className={className}>{children}</th>;
export const Td = ({ children, className, ...p }) => (
  <td {...p} className={className}>
    {children}
  </td>
);

/* ------------------------------ Table helpers: status dot, row menu, clickable row ------------------------------ */

const DOT = { Active: '#2F7D4F', Expiring: '#D08A12', Expired: '#C4402F' };

/** Permit status by color only. The name is kept for screen readers and the hover tooltip. */
export function StatusDot({ status }) {
  if (!status) return <span className="text-muted">—</span>;
  return <span role="img" aria-label={status} title={status} className="inline-block h-3 w-3 rounded-full align-middle" style={{ backgroundColor: DOT[status] || '#9AA9B2' }} />;
}

export function StatusLegend() {
  return (
    <span className="flex items-center gap-4 text-[12.5px] text-muted" aria-label="Status colors">
      {Object.entries(DOT).map(([k, c]) => (
        <span key={k} className="flex items-center gap-1.5"><span className="h-2.5 w-2.5 rounded-full" style={{ backgroundColor: c }} />{k}</span>
      ))}
    </span>
  );
}

/** The three-dot menu at the end of a row. items: [{ label, onClick, danger, disabled }] */
export function RowMenu({ items, label = 'Row actions' }) {
  const [pos, setPos] = useState(null);
  const btn = useRef(null);

  useEffect(() => {
    if (!pos) return undefined;
    const close = () => setPos(null);
    const onDown = (e) => !e.target.closest?.('[data-rowmenu]') && !btn.current?.contains(e.target) && close();
    const onKey = (e) => e.key === 'Escape' && close();
    document.addEventListener('mousedown', onDown);
    document.addEventListener('keydown', onKey);
    window.addEventListener('scroll', close, true);
    window.addEventListener('resize', close);
    return () => {
      document.removeEventListener('mousedown', onDown);
      document.removeEventListener('keydown', onKey);
      window.removeEventListener('scroll', close, true);
      window.removeEventListener('resize', close);
    };
  }, [pos]);

  const toggle = (e) => {
    e.stopPropagation();
    if (pos) return setPos(null);
    const r = btn.current.getBoundingClientRect();
    const flip = window.innerHeight - r.bottom < 40 + items.length * 40;
    return setPos({ right: window.innerWidth - r.right, ...(flip ? { bottom: window.innerHeight - r.top + 4 } : { top: r.bottom + 4 }) });
  };

  return (
    <>
      <button ref={btn} type="button" onClick={toggle} aria-label={label} aria-haspopup="menu" aria-expanded={!!pos} className="rounded-md p-1.5 text-muted transition-colors hover:bg-brand-light hover:text-brand">
        <MoreVertical size={18} />
      </button>
      {pos && createPortal(
        <div data-rowmenu role="menu" onClick={(e) => e.stopPropagation()} style={{ position: 'fixed', zIndex: 250, ...pos }} className="min-w-[210px] rounded-lg border border-line bg-card p-1 shadow-lg">
          {items.filter(Boolean).map((it) => (
            <button key={it.label} type="button" role="menuitem" disabled={it.disabled}
              onClick={() => { setPos(null); it.onClick(); }}
              className={cx('block w-full rounded-md px-3 py-2 text-left text-[14px] focus:outline-none disabled:text-muted disabled:hover:bg-transparent', it.danger ? 'text-red hover:bg-red-bg focus:bg-red-bg' : 'text-ink hover:bg-brand-light focus:bg-brand-light')}>
              {it.label}
            </button>
          ))}
        </div>,
        document.body
      )}
    </>
  );
}

/** A table row you can click (or focus and press Enter) to open the record. */
export function ClickRow({ onOpen, label, children }) {
  return (
    <tr data-row tabIndex={0} aria-label={label}
      onClick={onOpen}
      onKeyDown={(e) => e.target === e.currentTarget && e.key === 'Enter' && onOpen()}>
      {children}
    </tr>
  );
}

/** Wrap a control inside a clickable row so using it does not also open the row. */
export const Stop = ({ children, className }) => <div className={className} onClick={(e) => e.stopPropagation()}>{children}</div>;

export { cx };
