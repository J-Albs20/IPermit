import { useEffect, useId, useRef, useState } from 'react';
import { ChevronDown } from 'lucide-react';
import { Input } from './ui';

/** A text box that also drops down the values already on file: pick one, or just type a new one. */
export default function AddressInput({ label, value, onChange, options = [], error, required, disabled }) {
  const id = useId();
  const wrap = useRef(null);
  const [open, setOpen] = useState(false);
  const [active, setActive] = useState(-1);

  useEffect(() => {
    const away = (ev) => { if (wrap.current && !wrap.current.contains(ev.target)) setOpen(false); };
    document.addEventListener('mousedown', away);
    return () => document.removeEventListener('mousedown', away);
  }, []);

  // Everything is listed when the box is empty or already holds one of the choices; otherwise the list narrows as you type.
  const typed = (value || '').trim().toLowerCase();
  const exact = options.some((o) => o.toLowerCase() === typed);
  const list = !typed || exact ? options : options.filter((o) => o.toLowerCase().includes(typed));
  const shown = open && !disabled && list.length > 0;

  const choose = (o) => { onChange(o); setOpen(false); setActive(-1); };
  const onKeyDown = (ev) => {
    if (ev.key === 'ArrowDown') { ev.preventDefault(); setOpen(true); setActive((a) => Math.min(a + 1, list.length - 1)); }
    else if (ev.key === 'ArrowUp') { ev.preventDefault(); setActive((a) => Math.max(a - 1, 0)); }
    else if (ev.key === 'Enter' && shown && active >= 0) { ev.preventDefault(); choose(list[active]); }
    else if (ev.key === 'Escape' || ev.key === 'Tab') setOpen(false);
  };

  return (
    <div className="block">
      <label htmlFor={id} className="mb-1 block text-[13.5px] font-medium text-ink">
        {label}{required && <span className="text-red"> *</span>}
      </label>
      <div ref={wrap} className="relative">
        <Input id={id} role="combobox" aria-expanded={shown} aria-autocomplete="list" autoComplete="off" className="pr-8" disabled={disabled}
          value={value || ''} placeholder={disabled ? '' : 'Type or choose'} onFocus={() => setOpen(true)} onClick={() => setOpen(true)} onKeyDown={onKeyDown}
          onChange={(ev) => { onChange(ev.target.value); setOpen(true); setActive(-1); }} />
        {!disabled && <ChevronDown size={16} className="pointer-events-none absolute right-2.5 top-1/2 -translate-y-1/2 text-muted" aria-hidden="true" />}
        {shown && (
          <ul role="listbox" className="absolute z-20 mt-1 max-h-56 w-full overflow-auto rounded-md border border-line bg-card py-1 shadow-lg">
            {list.map((o, i) => (
              <li key={o} role="option" aria-selected={o === value}
                onMouseDown={(ev) => { ev.preventDefault(); choose(o); }} onMouseEnter={() => setActive(i)}
                className={`cursor-pointer px-3 py-1.5 text-[14px] ${i === active ? 'bg-brand-light text-brand-dark' : 'text-ink'} ${o === value ? 'font-semibold' : ''}`}>{o}</li>
            ))}
          </ul>
        )}
      </div>
      {error && <span data-invalid className="mt-1 block text-[12.5px] font-medium text-red">{error}</span>}
    </div>
  );
}

/** The four address parts as the keys of meta.address_options. */
export const ADDRESS_OPTION_KEY = { street: 'streets', barangay: 'barangays', city: 'cities', province: 'provinces' };
