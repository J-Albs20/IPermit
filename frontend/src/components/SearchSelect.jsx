import { useEffect, useMemo, useRef, useState } from 'react';
import { ChevronDown, Loader2, X } from 'lucide-react';
import { cx } from './ui';

/**
 * A dropdown with a search box. Each option shows two lines (see the sketches):
 *   name of establishment            Full name
 *   Entity No | Etracs ID | Status   Entity No | Job position
 *
 * Give it either `options` (a list, filtered here) or `fetcher(query)` (async, called while typing).
 *   renderOption(item) -> { title, subtitle }   how an item looks in the list
 *   renderValue(item)  -> { chip, text }        how the chosen item looks once picked (entity no + name)
 *   multiple + max     -> chips, up to `max`
 */
export default function SearchSelect({
  value,
  onChange,
  options,
  fetcher,
  renderOption,
  renderValue,
  getKey = (i) => i.id,
  getText = (i) => renderOption(i).title,
  placeholder = 'Select…',
  searchPlaceholder = 'Type to search…',
  minChars = 0,
  multiple = false,
  max = Infinity,
  disabled = false,
  invalid = false,
  emptyText = 'No matches.',
  note,
}) {
  const [open, setOpen] = useState(false);
  const [q, setQ] = useState('');
  const [remote, setRemote] = useState([]);
  const [loading, setLoading] = useState(false);
  const [failed, setFailed] = useState(false);
  const box = useRef(null);
  const input = useRef(null);
  const seq = useRef(0);

  const selected = multiple ? value || [] : value ? [value] : [];
  const selectedKeys = new Set(selected.map(getKey));

  useEffect(() => {
    if (!open) return undefined;
    const close = (e) => !box.current?.contains(e.target) && setOpen(false);
    document.addEventListener('mousedown', close);
    return () => document.removeEventListener('mousedown', close);
  }, [open]);

  // Remote search, debounced; a late answer for an old query is ignored.
  useEffect(() => {
    if (!open || !fetcher) return undefined;
    if (q.trim().length < minChars) {
      setRemote([]);
      setFailed(false);
      return undefined;
    }
    const mine = ++seq.current;
    setLoading(true);
    const t = setTimeout(async () => {
      try {
        const rows = await fetcher(q.trim());
        if (mine === seq.current) {
          setRemote(rows);
          setFailed(false);
        }
      } catch {
        if (mine === seq.current) {
          setRemote([]);
          setFailed(true);
        }
      } finally {
        if (mine === seq.current) setLoading(false);
      }
    }, 300);
    return () => clearTimeout(t);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [q, open]);

  const items = useMemo(() => {
    const base = fetcher ? remote : (options || []).filter((o) => getText(o).toLowerCase().includes(q.trim().toLowerCase()) || (renderOption(o).subtitle || '').toLowerCase().includes(q.trim().toLowerCase()));
    return multiple ? base.filter((i) => !selectedKeys.has(getKey(i))) : base;
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [fetcher, remote, options, q, value]);

  const pick = (item) => {
    if (multiple) {
      if (selected.length < max) onChange([...selected, item]);
      if (selected.length + 1 >= max) setOpen(false);
    } else {
      onChange(item);
      setOpen(false);
    }
    setQ('');
    if (multiple) input.current?.focus();
  };

  const shown = (item) => {
    const v = renderValue ? renderValue(item) : { text: renderOption(item).title };
    return v;
  };

  const needMore = fetcher && q.trim().length < minChars;

  return (
    <div ref={box} className="relative">
      <div
        role="combobox"
        aria-expanded={open}
        aria-haspopup="listbox"
        tabIndex={disabled || open ? -1 : 0}
        onClick={(e) => { e.preventDefault(); if (!disabled) setOpen(true); }}
        onKeyDown={(e) => e.target === e.currentTarget && (e.key === 'Enter' || e.key === ' ') && !disabled && (e.preventDefault(), setOpen(true))}
        className={cx(
          'flex min-h-[40px] w-full cursor-pointer items-center gap-2 rounded-md border bg-field px-2 py-1.5 text-[14px]',
          invalid ? 'border-red' : 'border-line',
          disabled && 'cursor-not-allowed bg-bg text-muted'
        )}
      >
        <div className="flex min-w-0 flex-1 flex-wrap items-center gap-1.5">
          {!open && selected.length === 0 && <span className="px-1 text-muted/80">{placeholder}</span>}
          {(open && !multiple ? [] : selected).map((item) => {
            const v = shown(item);
            return (
              <span key={getKey(item)} className="flex max-w-full items-center overflow-hidden rounded border border-line bg-card text-[13px]">
                {v.chip && <span className="bg-bg px-2 py-1 font-semibold text-muted">{v.chip}</span>}
                <span className="truncate px-2 py-1 text-ink">{v.text}</span>
                {multiple && !disabled && (
                  <button
                    type="button"
                    aria-label={`Remove ${v.text}`}
                    onClick={(e) => {
                      e.stopPropagation();
                      onChange(selected.filter((s) => getKey(s) !== getKey(item)));
                    }}
                    className="px-1.5 py-1 text-muted hover:text-red"
                  >
                    <X size={13} />
                  </button>
                )}
              </span>
            );
          })}
          {open && (
            <input
              ref={input}
              autoFocus
              value={q}
              onChange={(e) => setQ(e.target.value)}
              onKeyDown={(e) => {
                if (e.key === 'Escape' || e.key === 'Tab') setOpen(false);
                if (e.key === 'Enter') {
                  e.preventDefault();
                  if (!loading && !needMore && items[0]) pick(items[0]);
                }
              }}
              placeholder={searchPlaceholder}
              aria-label={searchPlaceholder}
              className="min-w-[120px] flex-1 border-0 bg-transparent px-1 py-0.5 text-[14px] text-ink outline-none"
            />
          )}
        </div>
        {!multiple && selected.length > 0 && !disabled && (
          <button
            type="button"
            aria-label="Clear"
            onClick={(e) => {
              e.stopPropagation();
              onChange(null);
            }}
            className="rounded p-1 text-muted hover:text-red"
          >
            <X size={14} />
          </button>
        )}
        <ChevronDown size={16} className="shrink-0 text-muted" onClick={(e) => { if (open) { e.preventDefault(); e.stopPropagation(); setOpen(false); } }} />
      </div>

      {open && (
        <div className="absolute z-40 mt-1 w-full rounded-md border border-line bg-card shadow-lg">
          <ul role="listbox" className="max-h-64 overflow-y-auto py-1">
            {loading && (
              <li className="flex items-center gap-2 px-3 py-2 text-[13px] text-muted">
                <Loader2 size={14} className="animate-spin" /> Searching…
              </li>
            )}
            {!loading && needMore && <li className="px-3 py-2 text-[13px] text-muted">Type at least {minChars} letters.</li>}
            {!loading && failed && <li className="px-3 py-2 text-[13px] text-red">Could not search right now.</li>}
            {!loading && !needMore && !failed && items.length === 0 && <li className="px-3 py-2 text-[13px] text-muted">{emptyText}</li>}
            {items.map((item) => {
              const o = renderOption(item);
              return (
                <li key={getKey(item)} role="option" aria-selected={selectedKeys.has(getKey(item))}>
                  <button type="button" onClick={() => pick(item)} className="block w-full px-3 py-2 text-left hover:bg-brand-light">
                    <span className="block text-[14px] font-semibold text-ink">{o.title}</span>
                    {o.subtitle && <span className="block text-[12.5px] text-muted">{o.subtitle}</span>}
                  </button>
                </li>
              );
            })}
          </ul>
        </div>
      )}
      {note && <p className="mt-1 text-[12px] text-muted">{note}</p>}
    </div>
  );
}

/* Ready-made option formats from the sketches ------------------------------------------------ */

/** Establishment / juridical: "Name" over "Entity No | Etracs ID | Status". */
export const establishmentOption = (e) => ({
  title: e.business_name,
  subtitle: [e.entity_no, e.etracs_id, e.status].filter(Boolean).join(' | '),
});
export const establishmentValue = (e) => ({ chip: e.entity_no, text: e.business_name });

/** Person: "Full name" over "Entity No | Job position". */
export const personOption = (p) => ({
  title: p.full_name,
  subtitle: [p.entity_no, p.position].filter(Boolean).join(' | '),
});
export const personValue = (p) => ({ chip: p.entity_no, text: p.full_name });