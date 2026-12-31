import { useEffect, useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { ClipboardCheck, Plus } from 'lucide-react';
import api, { errorMessage } from '../lib/api';
import { useMeta } from '../context/MetaContext';
import { Button, PageHeader, Select, StandardBadge, StatusBadge, useToast } from '../components/ui';
import { HBars, Legend, SplitBar, StackedBars } from '../components/Charts';
import StandardScale from '../components/StandardScale';
import { MONTHS, fmtDate } from '../lib/format';
import { DashboardSkeleton } from '../components/Skeletons';

const Section = ({ title, aside, children, className = '' }) => (
  <section className={className}>
    <div className="mb-3 flex items-end justify-between gap-3 border-b border-line pb-2">
      <h2 className="text-[18px]">{title}</h2>
      {aside}
    </div>
    {children}
  </section>
);

function Worklist({ title, empty, rows }) {
  return (
    <div className="mb-5 last:mb-0">
      <h3 className="mb-1 text-[14px] font-semibold text-ink">{title}</h3>
      {rows.length === 0 ? <p className="py-2 text-[13.5px] text-muted">{empty}</p> : <ul>{rows}</ul>}
    </div>
  );
}
const Item = ({ to, name, meta, right }) => (
  <li className="flex items-center justify-between gap-3 border-t border-line py-2 first:border-t-0">
    <div className="min-w-0"><Link to={to} className="block truncate font-medium text-brand hover:underline">{name}</Link><span className="text-[12.5px] text-muted">{meta}</span></div>
    <div className="shrink-0">{right}</div>
  </li>
);

export default function Dashboard() {
  const { meta } = useMeta();
  const toast = useToast();
  const navigate = useNavigate();
  const [year, setYear] = useState(String(new Date().getFullYear()));
  const [d, setD] = useState(null);

  useEffect(() => {
    setD(null);
    api.get('/dashboard', { params: { year } }).then((r) => setD(r.data)).catch((e) => toast(errorMessage(e), 'error'));
  }, [year, toast]);

  const t = d?.totals;
  const monthly = (rows) => rows.map((m) => ({ ...m, label: MONTHS[m.month - 1] }));
  const counts = d && Object.fromEntries(d.ratings.map((r) => [r.label, r.count]));

  return (
    <>
      <PageHeader title="Dashboard" subtitle="Where sanitary permits, health cards and inspections stand."
        actions={<>
          <Select value={year} onChange={(e) => setYear(e.target.value)} aria-label="Year" className="w-28">{(meta?.years || [year]).map((y) => <option key={y} value={y}>{y}</option>)}</Select>
          <Button variant="secondary" icon={ClipboardCheck} onClick={() => navigate('/inspections/new')}>New inspection</Button>
          <Button icon={Plus} onClick={() => navigate('/permits/new')}>New sanitary permit</Button></>} />
      {!d ? <DashboardSkeleton /> : (
        <div className="space-y-10">
          <div className="grid gap-10 lg:grid-cols-[minmax(0,1.45fr)_minmax(0,1fr)]">
            <div>
              <p className="flex flex-wrap items-baseline gap-x-3 gap-y-1"><span className="font-display text-[52px] font-semibold leading-none sm:text-[68px]">{t.permits}</span><span className="text-[18px] text-muted">sanitary permits issued in {d.year}</span></p>
              <div className="mt-6 max-w-[620px]">
                <p className="mb-2 text-[13.5px] font-medium">Permit status</p>
                <SplitBar parts={[{ label: 'Active', value: t.active, color: '#2F7D4F' }, { label: 'Expiring in 30 days', value: t.expiring, color: '#D08A12' }, { label: 'Expired', value: t.expired, color: '#C4402F' }]} height={18} />
                <p className="mb-2 mt-6 text-[13.5px] font-medium">Type of establishment</p>
                <SplitBar parts={[{ label: 'Food', value: t.food, color: '#0B6E8A' }, { label: 'Non-food', value: t.non_food, color: '#8DB9C6' }]} />
              </div>
              <dl className="mt-8 grid max-w-[620px] grid-cols-2 gap-x-8 gap-y-5 sm:grid-cols-4">
                {[['Health cards issued', t.health_cards, `${t.employees} employees listed`], ['Inspections', t.inspections, d.average_rating != null ? `average rating ${d.average_rating}%` : 'no food rating yet'], ['Sanitary orders', t.sanitary_orders, `issued in ${d.year}`], ['Not yet renewed', t.not_renewed, `for ${d.year}`]].map(([k, v, sub]) => (
                  <div key={k} className="border-l-2 border-line pl-3"><dt className="text-[13px] text-muted">{k}</dt><dd className="font-display text-[28px] font-semibold leading-tight">{v}</dd><dd className="text-[12.5px] text-muted">{sub}</dd></div>))}
              </dl>
            </div>

            <Section title="Needs attention">
              <div className="rounded-md border border-line bg-card p-4">
                <Worklist title="Expiring or expired" empty="Nothing to follow up." rows={d.expiring_soon.map((p) => <Item key={p.permit_no} to={`/permits/${p.establishment_id}`} name={p.business_name} meta={`${p.permit_no}, ${p.status === 'Expired' ? 'expired' : 'expires'} ${fmtDate(p.expires_at)}`} right={<StatusBadge status={p.status} />} />)} />
                <Worklist title={`Not yet renewed for ${d.year}`} empty="Every establishment is renewed." rows={d.not_renewed.map((p) => <Item key={p.establishment_id} to={`/permits/${p.establishment_id}`} name={p.business_name} meta={`Last permit ${p.last_year}`} right={<Link to="/permits/new" className="text-[13px] font-semibold text-brand hover:underline">Renew</Link>} />)} />
                <Worklist title="Lowest inspection ratings" empty="No low ratings." rows={d.low_rated.map((i) => <Item key={i.inspection_id} to={`/inspections/${i.inspection_id}/edit`} name={i.business_name} meta={`Inspected ${fmtDate(i.inspected_on)}`} right={<StandardBadge standard={i.standard} rating={i.rating} />} />)} />
              </div>
            </Section>
          </div>

          <div className="grid gap-10 lg:grid-cols-[minmax(0,1.45fr)_minmax(0,1fr)]">
            <Section title="Permits issued each month" aside={<Legend items={[{ label: 'New', color: '#0B6E8A' }, { label: 'Renewal', color: '#D08A12' }]} />}>
              <StackedBars ariaLabel="Permits issued each month" data={monthly(d.permits_by_month)} series={[{ key: 'new', label: 'New', color: '#0B6E8A' }, { key: 'renewal', label: 'Renewal', color: '#D08A12' }]} />
            </Section>
            <Section title="Food inspection ratings" aside={d.average_rating != null && <span className="text-[13px] text-muted">Average <b className="text-ink">{d.average_rating}%</b></span>}>
              <StandardScale counts={counts} rating={d.average_rating} />
            </Section>
          </div>

          <div className="grid gap-10 lg:grid-cols-2">
            <Section title="Inspections each month" aside={<Legend items={[{ label: 'Food', color: '#0B6E8A' }, { label: 'Non-food', color: '#8DB9C6' }]} />}>
              <StackedBars height={200} ariaLabel="Inspections each month" data={monthly(d.inspections_by_month)} series={[{ key: 'food', label: 'Food', color: '#0B6E8A' }, { key: 'non_food', label: 'Non-food', color: '#8DB9C6' }]} />
            </Section>
            <Section title="Permits by barangay"><HBars rows={d.by_barangay.map((b) => ({ label: b.barangay, value: b.total }))} color="#0B6E8A" /></Section>
          </div>
        </div>
      )}
    </>
  );
}
