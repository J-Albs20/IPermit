import { useEffect, useMemo, useRef, useState } from 'react';
import api, { errorMessage } from '../lib/api';
import { Button, Card, ClickRow, Empty, Input, Modal, PageHeader, Select, Stat, Td, Th, useToast } from '../components/ui';
import { HBars, Legend, StackedBars } from '../components/Charts';
import { PageSkeleton, TableSkeleton } from '../components/Skeletons';
import { today } from '../lib/format';

const TYPES = [
  { key: 'permits', label: 'Sanitary permits', short: 'Permits', color: '#0B6E8A' },
  { key: 'health_cards', label: 'Health certificates', short: 'Certificates', color: '#D08A12' },
  { key: 'inspections', label: 'Inspections', short: 'Inspections', color: '#1C7C4A' },
  { key: 'sanitary_orders', label: 'Sanitary orders', short: 'Orders', color: '#B42318' },
];
const PRESETS = [['7', 'Last 7 days'], ['30', 'Last 30 days'], ['90', 'Last 90 days'], ['365', 'Last 12 months'], ['custom', 'Custom period']];
const ROLE = { admin: 'Administrator', staff: 'Office staff', inspector: 'Inspector' };
const WEEKDAYS = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];

const addDays = (iso, n) => { const d = new Date(`${iso}T00:00:00`); d.setDate(d.getDate() + n); return d.toLocaleDateString('en-CA'); };
/** "Dec 22, 2026, 3:45 PM" from the server's "2026-12-22 15:45:00". */
const when = (s) => (s ? new Date(s.replace(' ', 'T')).toLocaleString('en-PH', { month: 'short', day: 'numeric', year: 'numeric', hour: 'numeric', minute: '2-digit' }) : '—');
const bars = (points) => points.map((p) => ({ ...p }));
const typeColor = (key) => TYPES.find((t) => t.key === key)?.color;

export default function AdminActivity() {
  const toast = useToast();
  const [preset, setPreset] = useState('30');
  const [custom, setCustom] = useState({ from: addDays(today(), -29), to: today() });
  const [data, setData] = useState(null);
  const [open, setOpen] = useState(null);

  const range = useMemo(() => (preset === 'custom' ? custom : { from: addDays(today(), -(Number(preset) - 1)), to: today() }), [preset, custom]);
  const valid = range.from && range.to && range.from <= range.to;

  useEffect(() => {
    if (!valid) return;
    setData(null);
    api.get('/admin/activity', { params: range }).then((r) => setData(r.data)).catch((e) => toast(errorMessage(e), 'error'));
  }, [range, valid, toast]);

  const topTotal = Math.max(1, ...(data?.accounts || []).map((a) => a.total));

  return (
    <>
      <PageHeader title="Account activity" subtitle="Which account added which documents, and when. Permits, health certificates, inspections and sanitary orders are counted by the day they were added." />

      <div className="mb-4 flex flex-wrap items-end gap-3">
        <div className="w-[200px]"><Select value={preset} onChange={(e) => setPreset(e.target.value)} aria-label="Period">{PRESETS.map(([k, v]) => <option key={k} value={k}>{v}</option>)}</Select></div>
        {preset === 'custom' && (
          <>
            <label className="text-[13px] text-muted">From<Input type="date" value={custom.from} max={custom.to} onChange={(e) => setCustom((c) => ({ ...c, from: e.target.value }))} /></label>
            <label className="text-[13px] text-muted">To<Input type="date" value={custom.to} min={custom.from} max={today()} onChange={(e) => setCustom((c) => ({ ...c, to: e.target.value }))} /></label>
          </>
        )}
        {data && <p className="pb-2 text-[13px] text-muted">{data.range.from} to {data.range.to}</p>}
      </div>
      {!valid && <p className="mb-4 text-[13.5px] text-red">The start date must be on or before the end date.</p>}

      {!data ? <PageSkeleton /> : (
        <div className="space-y-5">
          <Card>
            <div className="grid grid-cols-2 gap-x-6 gap-y-5 lg:grid-cols-5">
              <Stat label="All documents added" value={data.totals.all} />
              {TYPES.map((t) => <Stat key={t.key} label={t.label} value={data.totals[t.key]} color={t.color} />)}
            </div>
          </Card>

          <Card title="Documents added" actions={<Legend items={TYPES.map((t) => ({ label: t.short, color: t.color }))} />}>
            {data.totals.all === 0 ? <Empty>No documents were added in this period.</Empty>
              : <StackedBars ariaLabel="Documents added in the period" data={bars(data.series.points)} series={TYPES.map((t) => ({ key: t.key, label: t.label, color: t.color }))} />}
            <p className="mt-1 text-[12.5px] text-muted">Each bar is one {data.series.unit}.</p>
          </Card>

          <Card title="Per account" bodyClass="p-0">
            <table>
              <thead><tr>
                <Th>Account</Th><Th className="hidden md:table-cell w-[120px]">Role</Th>
                {TYPES.map((t) => <Th key={t.key} className="hidden w-[100px] text-center lg:table-cell">{t.short}</Th>)}
                <Th className="w-[190px]">Total in the period</Th><Th className="hidden w-[190px] xl:table-cell">Last document added</Th>
              </tr></thead>
              <tbody>
                {data.accounts.map((a) => (
                  <ClickRow key={a.id} label={`See what ${a.name} added`} onOpen={() => setOpen(a)}>
                    <Td><span className="font-semibold text-ink">{a.name}</span>{!a.is_active && <span className="ml-2 text-[12px] text-muted">(disabled)</span>}<span className="block text-[12.5px] text-muted">{a.email}</span></Td>
                    <Td className="hidden md:table-cell">{ROLE[a.role]}</Td>
                    {TYPES.map((t) => <Td key={t.key} className="hidden text-center lg:table-cell">{a.counts[t.key]}</Td>)}
                    <Td>
                      <span className="flex items-center gap-2"><span className="w-8 text-right font-semibold text-ink">{a.total}</span>
                        <span className="h-2.5 flex-1 rounded-sm bg-bg"><span className="block h-2.5 rounded-sm bg-brand" style={{ width: `${(a.total / topTotal) * 100}%` }} /></span></span>
                    </Td>
                    <Td className="hidden text-[13px] xl:table-cell">{a.last_at ? when(a.last_at) : <span className="text-muted">Nothing yet</span>}</Td>
                  </ClickRow>))}
                {data.unlinked.total > 0 && (
                  <tr className="bg-bg/60">
                    <Td><span className="font-semibold text-ink">Not linked to an account</span><span className="block text-[12.5px] text-muted">Added before accounts were tracked, imported, or by someone no longer listed</span></Td>
                    <Td className="hidden md:table-cell">—</Td>
                    {TYPES.map((t) => <Td key={t.key} className="hidden text-center lg:table-cell">{data.unlinked[t.key]}</Td>)}
                    <Td><span className="font-semibold text-ink">{data.unlinked.total}</span></Td>
                    <Td className="hidden xl:table-cell">—</Td>
                  </tr>)}
              </tbody>
            </table>
          </Card>
        </div>)}

      {open && <ActivityDetail account={open} range={range} onClose={() => setOpen(null)} />}
    </>
  );
}

function ActivityDetail({ account, range, onClose }) {
  const toast = useToast();
  const [d, setD] = useState(null);
  const closeRef = useRef(onClose);
  closeRef.current = onClose;

  useEffect(() => {
    api.get(`/admin/activity/${account.id}`, { params: range }).then((r) => setD(r.data)).catch((e) => { toast(errorMessage(e), 'error'); closeRef.current(); });
  }, [account.id, range, toast]);

  const hours = d ? d.by_hour.map((n, h) => ({ label: String(h), n })) : [];
  return (
    <Modal title={account.name} wide onClose={onClose} footer={<Button variant="secondary" onClick={onClose}>Close</Button>}>
      <p className="-mt-1 mb-4 text-[13.5px] text-muted">{ROLE[account.role]} · {account.email}{account.first_at ? ` · first document ${when(account.first_at)}` : ''}</p>
      {!d ? <TableSkeleton cols={4} rows={5} /> : (
        <div className="space-y-5">
          <div className="grid grid-cols-2 gap-x-6 gap-y-4 sm:grid-cols-5">
            <Stat label="Documents added" value={d.counts.all} />
            {TYPES.map((t) => <Stat key={t.key} label={t.short} value={d.counts[t.key]} color={t.color} />)}
          </div>

          {d.counts.all === 0 ? <Empty>This account added no documents in the period.</Empty> : (
            <>
              <section>
                <div className="mb-2 flex flex-wrap items-center justify-between gap-2"><h3 className="text-[14px] font-semibold text-ink">When they were added</h3><Legend items={TYPES.map((t) => ({ label: t.short, color: t.color }))} /></div>
                <StackedBars height={190} ariaLabel={`Documents added by ${account.name}`} data={bars(d.series.points)} series={TYPES.map((t) => ({ key: t.key, label: t.label, color: t.color }))} />
              </section>
              <div className="grid gap-6 md:grid-cols-2">
                <section>
                  <h3 className="mb-2 text-[14px] font-semibold text-ink">Time of day (hour, 0 to 23)</h3>
                  <StackedBars height={170} ariaLabel="Documents added by hour of the day" data={hours} series={[{ key: 'n', label: 'Documents', color: '#0B6E8A' }]} />
                </section>
                <section>
                  <h3 className="mb-2 text-[14px] font-semibold text-ink">Day of the week</h3>
                  <HBars rows={WEEKDAYS.map((w, i) => ({ label: w, value: d.by_weekday[i] }))} />
                </section>
              </div>
              <section>
                <h3 className="mb-2 text-[14px] font-semibold text-ink">Latest documents</h3>
                <div className="max-h-72 overflow-auto rounded-md border border-line">
                  <table>
                    <thead><tr><Th className="w-[190px]">When</Th><Th className="w-[170px]">Document</Th><Th className="w-[150px]">Number</Th><Th>For</Th></tr></thead>
                    <tbody>{d.recent.map((r) => (
                      <tr key={`${r.type}-${r.number}-${r.at}`}>
                        <Td className="text-[13px]">{when(r.at)}</Td>
                        <Td><span className="mr-2 inline-block h-2.5 w-2.5 rounded-sm align-middle" style={{ backgroundColor: typeColor(r.type) }} />{r.label}</Td>
                        <Td className="font-semibold">{r.number}</Td>
                        <Td>{r.subject || <span className="text-muted">—</span>}</Td>
                      </tr>))}</tbody>
                  </table>
                </div>
                {d.counts.all > d.recent.length && <p className="mt-1.5 text-[12.5px] text-muted">The latest {d.recent.length} of {d.counts.all} are listed.</p>}
              </section>
            </>)}
        </div>)}
    </Modal>
  );
}
