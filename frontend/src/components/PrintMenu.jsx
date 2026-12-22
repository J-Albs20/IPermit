import { useEffect, useRef, useState } from 'react';
import { ChevronDown, CreditCard, FlipHorizontal, Layers, Printer } from 'lucide-react';
import { Button } from './ui';

const OPTIONS = [
  { side: 'front', icon: CreditCard, title: 'Front side', hint: 'Photo, name and certificate details' },
  { side: 'back', icon: FlipHorizontal, title: 'Back side', hint: 'Notice and blank exam tables' },
  { side: 'both', icon: Layers, title: 'Both sides', hint: 'Front, then back, for a double-sided printer' },
];

/**
 * One "Print" button that opens a menu to choose the side of the health certificate.
 * onPrint(side) is called with 'front' | 'back' | 'both'. up = open the menu upward (for a modal footer).
 */
export default function PrintMenu({ onPrint, label = 'Print', variant = 'primary', size = 'md', disabled, up = false, align = 'right' }) {
  const [open, setOpen] = useState(false);
  const ref = useRef(null);
  const triggerRef = useRef(null);

  useEffect(() => {
    if (!open) return undefined;
    const outside = (e) => !ref.current?.contains(e.target) && setOpen(false);
    const key = (e) => {
      if (e.key === 'Escape') { setOpen(false); triggerRef.current?.focus(); }
      if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
        e.preventDefault();
        const items = [...ref.current.querySelectorAll('[role="menuitem"]')];
        const at = items.indexOf(document.activeElement);
        items[(at + (e.key === 'ArrowDown' ? 1 : -1) + items.length) % items.length]?.focus();
      }
    };
    document.addEventListener('mousedown', outside);
    document.addEventListener('keydown', key);
    ref.current?.querySelector('[role="menuitem"]')?.focus();
    return () => { document.removeEventListener('mousedown', outside); document.removeEventListener('keydown', key); };
  }, [open]);

  const choose = (side) => { setOpen(false); onPrint(side); };

  return (
    <div ref={ref} className="relative inline-block">
      <span ref={triggerRef} className="inline-block">
        <Button variant={variant} size={size} icon={Printer} disabled={disabled} onClick={() => setOpen((v) => !v)} aria-haspopup="menu" aria-expanded={open}>
          {label}
          <ChevronDown size={15} className={`-mr-1 transition-transform ${open ? 'rotate-180' : ''}`} />
        </Button>
      </span>
      {open && (
        <div role="menu" aria-label="Choose the side to print"
          className={`absolute z-30 w-[290px] rounded-lg border border-line bg-card p-1.5 shadow-xl ${up ? 'bottom-full mb-1.5' : 'mt-1.5'} ${align === 'right' ? 'right-0' : 'left-0'}`}>
          <p className="px-2.5 pb-1.5 pt-1 text-[11.5px] font-semibold uppercase tracking-wide text-muted">Print health certificate</p>
          {OPTIONS.map(({ side, icon: Icon, title, hint }) => (
            <button key={side} type="button" role="menuitem" onClick={() => choose(side)}
              className="flex w-full items-start gap-3 rounded-md px-2.5 py-2 text-left hover:bg-brand-light focus:bg-brand-light focus:outline-none">
              <span className="mt-0.5 flex h-8 w-8 flex-none items-center justify-center rounded-md bg-brand-light text-brand"><Icon size={17} /></span>
              <span className="min-w-0">
                <span className="block text-[14px] font-semibold text-ink">{title}</span>
                <span className="block text-[12.5px] leading-snug text-muted">{hint}</span>
              </span>
            </button>
          ))}
          <p className="mt-1 border-t border-line px-2.5 pb-1 pt-2 text-[12px] text-muted">Prints on a quarter of a short bond sheet.</p>
        </div>
      )}
    </div>
  );
}
