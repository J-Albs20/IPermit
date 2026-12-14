/*
 * Loading states drawn as the screen they stand in for: same header, same ledger columns, same sheet borders.
 * The bars share one sweep (see .skeleton in index.css), so the whole screen reads as a single wave.
 */

const cx = (...c) => c.filter(Boolean).join(' ');
const WIDTHS = ['w-3/4', 'w-1/2', 'w-5/6', 'w-2/3', 'w-2/5', 'w-4/5'];

export const Bar = ({ className, style }) => <span aria-hidden="true" style={style} className={cx('skeleton block h-3.5', className)} />;

// Announces "Loading" once to screen readers, however many bars sit inside.
export const Busy = ({ children, className }) => (
  <div role="status" aria-busy="true" className={className}>
    <span className="sr-only">Loading…</span>
    {children}
  </div>
);

/* ------------------------------ Ledger ------------------------------ */

/** Goes inside <Card bodyClass="p-0">, where the real table would be. `lead`/`trail` mirror a checkbox and an actions column. */
export function TableSkeleton({ cols = 6, rows = 8, lead, trail }) {
  const col = (i) => (i >= 3 ? 'hidden md:table-cell' : '');
  return (
    <Busy>
      <table aria-hidden="true">
        <colgroup>
          {lead && <col className="w-11" />}
          {Array.from({ length: cols }, (_, i) => <col key={i} className={i === 0 ? 'w-[130px]' : undefined} />)}
          {trail && <col className="w-12" />}
        </colgroup>
        <thead>
          <tr>
            {lead && <th><Bar className="h-3.5 w-3.5" /></th>}
            {Array.from({ length: cols }, (_, i) => <th key={i} className={col(i)}><Bar className={cx('h-3', i % 2 ? 'w-2/3' : 'w-1/2')} /></th>)}
            {trail && <th />}
          </tr>
        </thead>
        <tbody>
          {Array.from({ length: rows }, (_, r) => (
            <tr key={r}>
              {lead && <td><Bar className="h-3.5 w-3.5" /></td>}
              {Array.from({ length: cols }, (_, c) => (
                <td key={c} className={col(c)}><Bar className={WIDTHS[(r * 2 + c * 3) % WIDTHS.length]} /></td>
              ))}
              {trail && <td><Bar className="mx-auto h-4 w-1.5" /></td>}
            </tr>
          ))}
        </tbody>
      </table>
    </Busy>
  );
}

/* ------------------------------ Page pieces ------------------------------ */

export const HeaderSkeleton = ({ actions = 2 }) => (
  <div className="mb-6 flex flex-wrap items-end justify-between gap-x-6 gap-y-3" aria-hidden="true">
    <div className="min-w-0 space-y-2.5">
      <Bar className="h-8 w-56" />
      <Bar className="h-3.5 w-80 max-w-full" />
    </div>
    <div className="flex gap-2">{Array.from({ length: actions }, (_, i) => <Bar key={i} className="h-[38px] w-32 rounded-md" />)}</div>
  </div>
);

export const StatSkeleton = () => (
  <div className="border-l-2 border-line pl-3" aria-hidden="true">
    <Bar className="h-3 w-16" />
    <Bar className="mt-2 h-7 w-14" />
  </div>
);

/** Fallback while a page's code or the session loads: a header and a ledger. */
export const PageSkeleton = () => (
  <Busy>
    <HeaderSkeleton />
    <div className="rounded-md border border-line bg-card"><div className="ledger overflow-hidden"><TableSkeleton cols={6} rows={8} /></div></div>
  </Busy>
);

/** A page that is a form: header, then a sheet of label-left, field-right rows. */
export const FormSkeleton = ({ fields = 6 }) => (
  <Busy>
    <HeaderSkeleton />
    <section>
      <Bar className="mb-3 h-5 w-44" />
      <div className="rounded-md border border-line bg-card p-5" aria-hidden="true">
        <div className="rows">
          {Array.from({ length: fields }, (_, i) => (
            <div key={i} className="field">
              <div className="field-label"><Bar className={i % 2 ? 'w-28' : 'w-36'} /></div>
              <Bar className="h-[38px] w-full rounded-md" />
            </div>
          ))}
        </div>
      </div>
    </section>
  </Busy>
);

/** A record page: back link, identity block, tabs, a ledger. */
export const DetailSkeleton = () => (
  <Busy>
    <div aria-hidden="true">
      <Bar className="mb-3 h-3.5 w-32" />
      <div className="mb-6 flex flex-wrap items-start gap-4 border-b border-line pb-6">
        <Bar className="h-20 w-20 shrink-0 rounded-md" />
        <div className="min-w-0 flex-1 space-y-2.5">
          <Bar className="h-8 w-72 max-w-full" />
          <Bar className="w-48" />
          <div className="grid gap-x-8 gap-y-2.5 pt-1 sm:grid-cols-2"><Bar className="w-3/4" /><Bar className="w-2/3" /><Bar className="w-full sm:col-span-2" /></div>
        </div>
        <div className="flex gap-2"><Bar className="h-[38px] w-20 rounded-md" /><Bar className="h-[38px] w-28 rounded-md" /></div>
      </div>
      <div className="mb-4 flex gap-6 border-b border-line pb-3"><Bar className="h-4 w-20" /><Bar className="h-4 w-24" /><Bar className="h-4 w-16" /></div>
    </div>
    <div className="rounded-md border border-line bg-card"><div className="ledger overflow-hidden"><TableSkeleton cols={5} rows={5} trail /></div></div>
  </Busy>
);

/* ------------------------------ Dashboard ------------------------------ */

const COLUMNS = [38, 52, 44, 70, 58, 82, 64, 48, 74, 56, 40, 66];
const ChartSkeleton = ({ height = 220 }) => (
  <div className="flex items-end gap-2 border-b border-line" style={{ height }} aria-hidden="true">
    {COLUMNS.map((h, i) => <Bar key={i} className="h-auto flex-1 rounded-b-none" style={{ height: `${h}%` }} />)}
  </div>
);
const RowsSkeleton = ({ n = 3 }) => (
  <div className="space-y-4" aria-hidden="true">
    {Array.from({ length: n }, (_, i) => (
      <div key={i} className="flex items-center justify-between gap-4"><div className="min-w-0 flex-1 space-y-2"><Bar className="w-2/3" /><Bar className="h-3 w-1/2" /></div><Bar className="h-5 w-16 rounded-full" /></div>
    ))}
  </div>
);
const Titled = ({ children, width = 'w-44' }) => (<section><Bar className={cx('mb-3 h-5', width)} />{children}</section>);

export const DashboardSkeleton = () => (
  <Busy className="space-y-10">
    <div className="grid gap-10 lg:grid-cols-[minmax(0,1.45fr)_minmax(0,1fr)]" aria-hidden="true">
      <div>
        <div className="flex items-baseline gap-3"><Bar className="h-14 w-28" /><Bar className="h-4 w-56" /></div>
        <div className="mt-6 max-w-[620px] space-y-6">
          <div><Bar className="mb-2 h-3.5 w-24" /><Bar className="h-[18px] w-full" /></div>
          <div><Bar className="mb-2 h-3.5 w-40" /><Bar className="h-3.5 w-full" /></div>
        </div>
        <div className="mt-8 grid max-w-[620px] grid-cols-2 gap-x-8 gap-y-5 sm:grid-cols-4">{Array.from({ length: 4 }, (_, i) => <StatSkeleton key={i} />)}</div>
      </div>
      <Titled width="w-36"><div className="rounded-md border border-line bg-card p-4"><RowsSkeleton n={5} /></div></Titled>
    </div>
    <div className="grid gap-10 lg:grid-cols-[minmax(0,1.45fr)_minmax(0,1fr)]" aria-hidden="true">
      <Titled width="w-64"><ChartSkeleton /></Titled>
      <Titled><div className="space-y-3 pt-1">{[88, 64, 40, 22].map((w, i) => <Bar key={i} className="h-5" style={{ width: `${w}%` }} />)}</div></Titled>
    </div>
    <div className="grid gap-10 lg:grid-cols-2" aria-hidden="true">
      <Titled width="w-52"><ChartSkeleton height={200} /></Titled>
      <Titled width="w-48"><div className="space-y-3">{[92, 70, 58, 41, 30, 18].map((w, i) => <div key={i} className="flex items-center gap-3"><Bar className="w-24 shrink-0" /><Bar className="h-4" style={{ width: `${w}%` }} /></div>)}</div></Titled>
    </div>
  </Busy>
);

/* ------------------------------ Map, modal, shell ------------------------------ */

export const MapSkeleton = () => (
  <Busy className="absolute inset-0"><Bar className="h-full w-full rounded-none" /></Busy>
);

export const ModalSkeleton = ({ rows = 7 }) => (
  <Busy>
    <div className="space-y-3.5" aria-hidden="true">
      {Array.from({ length: rows }, (_, i) => (
        <div key={i} className="grid grid-cols-[8rem_minmax(0,1fr)] items-center gap-4 border-b border-line pb-3"><Bar className="w-20" /><Bar className={WIDTHS[(i * 2) % WIDTHS.length]} /></div>
      ))}
    </div>
  </Busy>
);

/** The whole app while the session is checked: the sidebar as it will be, the page as a skeleton. */
export function ShellSkeleton() {
  return (
    <div className="flex h-screen bg-bg">
      <aside className="hidden h-full w-60 flex-col bg-pine lg:flex" aria-hidden="true">
        <div className="border-b border-white/10 px-5 py-5 leading-tight">
          <span className="block font-display text-[21px] font-semibold text-white">Sanitary Station</span>
          <span className="mt-0.5 block text-[12.5px] text-white/60">City Health Office, San Carlos</span>
        </div>
        <div className="flex-1 space-y-2 px-3 py-4">{Array.from({ length: 8 }, (_, i) => <div key={i} className="skeleton-dark h-10 rounded-md" />)}</div>
      </aside>
      <div className="flex min-w-0 flex-1 flex-col">
        <div className="flex h-12 shrink-0 items-center bg-pine px-4 lg:hidden"><span className="font-display text-[17px] font-semibold text-white">Sanitary Station</span></div>
        <main className="flex-1 overflow-hidden px-4 py-7 sm:px-8"><div className="mx-auto w-full max-w-[1280px]"><PageSkeleton /></div></main>
      </div>
    </div>
  );
}
