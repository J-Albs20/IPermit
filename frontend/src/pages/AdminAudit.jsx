import { Fragment, useCallback, useEffect, useState } from 'react';
import { Search } from 'lucide-react';
import api, { errorMessage } from '../lib/api';
import { Card, Empty, Input, PageHeader, Pagination, Select, Td, Th, useToast } from '../components/ui';
import { TableSkeleton } from '../components/Skeletons';
import { today } from '../lib/format';

const ACTIONS = {
  created: ['Created', 'bg-green-bg text-green'],
  updated: ['Changed', 'bg-brand-light text-brand-dark'],
  deleted: ['Deleted', 'bg-red-bg text-red'],
  login: ['Signed in', 'bg-bg text-muted ring-1 ring-line'],
  login_failed: ['Failed sign-in', 'bg-yellow-bg text-yellow'],
  password_changed: ['Password changed', 'bg-bg text-ink ring-1 ring-line'],
};
const TYPES = { permit: 'Sanitary permit', health_card: 'Health certificate', inspection: 'Inspection', sanitary_order: 'Sanitary order', establishment: 'Establishment', personnel: 'Personnel', account: 'Account', document_format: 'Document format' };
const PERIODS = [['', 'All time'], ['0', 'Today'], ['7', 'Last 7 days'], ['30', 'Last 30 days'], ['90', 'Last 90 days']];

const addDays = (iso, n) => { const d = new Date(`${iso}T00:00:00`); d.setDate(d.getDate() + n); return d.toLocaleDateString('en-CA'); };
const when = (s) => new Date(s).toLocaleString('en-PH', { month: 'short', day: 'numeric', year: 'numeric', hour: 'numeric', minute: '2-digit' });
const human = (k) => k.replace(/_/g, ' ');
const show = (v) => (v === null || v === undefined || v === '' ? '(empty)' : typeof v === 'object' ? JSON.stringify(v) : String(v));

function Details({ log }) {
  const ch = log.changes || {};
  const keys = Object.keys(ch);
  if (!keys.length) return <p className="text-[13px] text-muted">No more details.</p>;
  const changed = log.action === 'updated';
  return (
    <div>
      <p className="mb-1.5 text-[12.5px] font-semibold text-muted">{changed ? 'What changed' : log.action === 'deleted' ? 'The record as it was when deleted' : 'The record as it was created'}</p>
      <dl className="grid gap-x-6 gap-y-1 text-[13px] sm:grid-cols-2">
        {keys.filter((k) => changed || (ch[k] !== null && ch[k] !== '')).map((k) => (
          <div key={k} className="flex gap-2"><dt className="w-40 flex-none capitalize text-muted">{human(k)}</dt>
            <dd className="min-w-0 break-words text-ink">{changed ? <><span className="text-muted line-through">{show(ch[k].from)}</span> <span aria-hidden="true">→</span> <b>{show(ch[k].to)}</b></> : show(ch[k])}</dd></div>))}
      </dl>
    </div>
  );
}

export default function AdminAudit() {
  const toast = useToast();
  const [q, setQ] = useState('');
  const [term, setTerm] = useState('');
  const [action, setAction] = useState('');
  const [type, setType] = useState('');
  const [period, setPeriod] = useState('');
  const [pageNo, setPageNo] = useState(1);
  const [page, setPage] = useState(null);
  const [loading, setLoading] = useState(true);
  const [open, setOpen] = useState(null);

  useEffect(() => { const t = setTimeout(() => { setTerm(q); setPageNo(1); }, 350); return () => clearTimeout(t); }, [q]);
  const load = useCallback(() => {
    setLoading(true);
    const params = { q: term || undefined, action: action || undefined, type: type || undefined, page: pageNo, from: period === '' ? undefined : addDays(today(), -Number(period)) };
    api.get('/admin/audit', { params }).then((r) => setPage(r.data)).catch((e) => toast(errorMessage(e), 'error')).finally(() => setLoading(false));
  }, [term, action, type, period, pageNo, toast]);
  useEffect(() => { load(); }, [load]);
  const pick = (setter) => (e) => { setter(e.target.value); setPageNo(1); setOpen(null); };
  const rows = page?.data || [];

  return (
    <>
      <PageHeader title="Audit log" subtitle="Who created, changed or deleted what, and who signed in. A deleted record keeps its data here. Passwords are never recorded." />
      <Card bodyClass="p-0">
        <div className="grid gap-2 border-b border-line p-3 sm:grid-cols-2 lg:grid-cols-4">
          <div className="relative"><Search size={15} className="absolute left-3 top-3 text-muted" /><Input className="pl-9" placeholder="Search name, number or text" value={q} onChange={(e) => setQ(e.target.value)} aria-label="Search" /></div>
          <Select value={action} onChange={pick(setAction)} aria-label="Action"><option value="">Every action</option>{Object.entries(ACTIONS).map(([k, [v]]) => <option key={k} value={k}>{v}</option>)}</Select>
          <Select value={type} onChange={pick(setType)} aria-label="Kind of record"><option value="">Every kind of record</option>{Object.entries(TYPES).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</Select>
          <Select value={period} onChange={pick(setPeriod)} aria-label="Period">{PERIODS.map(([k, v]) => <option key={k} value={k}>{v}</option>)}</Select>
        </div>
        {loading ? <TableSkeleton cols={5} rows={8} /> : rows.length === 0 ? <Empty>Nothing in the log matches.</Empty> : (
          <table className="min-w-[720px]">
            <thead><tr><Th className="w-[180px]">When</Th><Th className="w-[170px]">Who</Th><Th className="w-[150px]">Action</Th><Th>What</Th><Th className="hidden w-[150px] lg:table-cell">Record</Th></tr></thead>
            <tbody>{rows.map((l) => {
              const [label, tone] = ACTIONS[l.action] || [l.action, 'bg-bg text-muted'];
              const expandable = !!l.changes && Object.keys(l.changes).length > 0;
              return (
                <Fragment key={l.id}>
                  <tr className={expandable ? 'cursor-pointer hover:bg-bg/60' : ''} onClick={() => expandable && setOpen(open === l.id ? null : l.id)} aria-expanded={expandable ? open === l.id : undefined}>
                    <Td className="text-[13px]">{when(l.created_at)}</Td>
                    <Td className="font-semibold text-ink">{l.actor}</Td>
                    <Td><span className={`inline-block rounded-full px-2.5 py-0.5 text-[12px] font-semibold ${tone}`}>{label}</span></Td>
                    <Td>{l.summary}{expandable && <span className="ml-2 text-[12px] text-brand">{open === l.id ? 'Hide details' : 'Details'}</span>}</Td>
                    <Td className="hidden text-[13px] text-muted lg:table-cell">{TYPES[l.subject_type] || ''}{l.ip ? <span className="block text-[12px]">{l.ip}</span> : null}</Td>
                  </tr>
                  {open === l.id && <tr><td colSpan={5} className="bg-bg/70 px-4 py-3"><Details log={l} /></td></tr>}
                </Fragment>);
            })}</tbody>
          </table>)}
        <Pagination page={page} onPage={(n) => { setPageNo(n); setOpen(null); }} />
      </Card>
    </>
  );
}
