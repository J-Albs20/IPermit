import { useEffect, useState } from 'react';
import { Printer } from 'lucide-react';
import { useNavigate } from 'react-router-dom';
import api, { errorMessage } from '../lib/api';
import { useMeta } from '../context/MetaContext';
import { Button, Card, ClassBadge, ClickRow, Menu, PageHeader, Select, Spinner, Stat, StatusDot, StatusLegend, Td, Th, useToast } from '../components/ui';
import { fmtDate } from '../lib/format';
import { printHealthCards, printPermits, printSummary } from '../lib/printActions';

export default function Reports() {
  const { meta } = useMeta();
  const toast = useToast();
  const navigate = useNavigate();
  const [f, setF] = useState({ year: String(new Date().getFullYear()), classification: '', barangay: '' });
  const [r, setR] = useState(null);
  const [sel, setSel] = useState(new Set());

  useEffect(() => {
    setR(null); setSel(new Set());
    api.get('/reports/summary', { params: Object.fromEntries(Object.entries(f).filter(([, v]) => v)) }).then((x) => setR(x.data)).catch((e) => toast(errorMessage(e), 'error'));
  }, [f, toast]);

  const set = (k) => (e) => setF((x) => ({ ...x, [k]: e.target.value }));
  const label = [`Year ${f.year}`, f.classification ? (f.classification === 'food' ? 'Food' : 'Non-food') : 'Food and non-food', f.barangay || 'All barangays'].join(', ');
  const ids = sel.size ? [...sel] : r?.rows.map((x) => x.establishment_id) || [];
  const all = r && r.rows.length > 0 && sel.size === r.rows.length;
  const toggle = (id) => setSel((s) => { const n = new Set(s); n.has(id) ? n.delete(id) : n.add(id); return n; });

  return (
    <>
      <PageHeader title="Summary reports" subtitle="Sanitary permits and health cards for the year. Select rows to batch print; with none selected, everything listed is printed."
        actions={<>
          <Button variant="secondary" icon={Printer} disabled={!r} onClick={() => printSummary(toast, meta, r, label)}>Print summary</Button>
          <Menu label={`Batch print (${ids.length})`} icon={Printer} size="md" disabled={!ids.length} items={[
            { label: 'Sanitary permits', onClick: () => printPermits(toast, meta, ids, f.year) },
            { label: 'Health cards', onClick: () => printHealthCards(toast, meta, { establishmentIds: ids }) }]} /></>} />
      <Card className="mb-4"><div className="grid gap-2 sm:grid-cols-3">
        <Select value={f.year} onChange={set('year')} aria-label="Year">{meta?.years.map((y) => <option key={y} value={y}>{y}</option>)}</Select>
        <Select value={f.classification} onChange={set('classification')} aria-label="Type"><option value="">Food and non-food</option><option value="food">Food</option><option value="non_food">Non-food</option></Select>
        <Select value={f.barangay} onChange={set('barangay')} aria-label="Barangay"><option value="">All barangays</option>{meta?.barangays.map((b) => <option key={b}>{b}</option>)}</Select>
      </div></Card>
      {!r ? <Spinner /> : (
        <>
          <div className="mb-8 grid grid-cols-2 gap-5 md:grid-cols-4 xl:grid-cols-8">
            <Stat label="Permits" value={r.totals.permits} /><Stat label="Food" value={r.totals.food} /><Stat label="Non-food" value={r.totals.non_food} />
            <Stat label="Active" value={r.totals.active} color="#1C7C4A" /><Stat label="Expiring" value={r.totals.expiring} color="#A85F00" /><Stat label="Expired" value={r.totals.expired} color="#B42318" />
            <Stat label="Employees" value={r.totals.employees} /><Stat label="Health cards" value={r.totals.health_cards} />
          </div>
          <Card title="By barangay" bodyClass="p-0" className="mb-8">
            <table>
              <thead><tr><Th>Barangay</Th><Th className="w-[84px]">Permits</Th><Th className="w-[72px] hidden md:table-cell">Food</Th><Th className="w-[116px] hidden md:table-cell">Non-food</Th><Th className="w-[80px] hidden sm:table-cell">Active</Th><Th className="w-[92px] hidden sm:table-cell">Expiring</Th><Th className="w-[84px] hidden sm:table-cell">Expired</Th><Th className="w-[104px] hidden lg:table-cell">Employees</Th><Th className="w-[110px]">Health cards</Th></tr></thead>
              <tbody>{r.by_barangay.map((b) => <tr key={b.barangay}><Td className="font-semibold">{b.barangay}</Td><Td>{b.permits}</Td><Td className="hidden md:table-cell">{b.food}</Td><Td className="hidden md:table-cell">{b.non_food}</Td><Td className="hidden sm:table-cell">{b.active}</Td><Td className="hidden sm:table-cell">{b.expiring}</Td><Td className="hidden sm:table-cell">{b.expired}</Td><Td className="hidden lg:table-cell">{b.employees}</Td><Td>{b.health_cards}</Td></tr>)}
                {!r.by_barangay.length && <tr><Td colSpan="9" className="text-center text-muted">No permits for these filters.</Td></tr>}</tbody>
            </table>
          </Card>
          <Card title="Establishments" bodyClass="p-0" actions={<StatusLegend />}>
            <table>
              <thead><tr>
                <Th className="w-11"><input type="checkbox" aria-label="Select all" checked={all} onChange={() => setSel(all ? new Set() : new Set(r.rows.map((x) => x.establishment_id)))} /></Th>
                <Th className="w-[150px] hidden md:table-cell">Permit no.</Th><Th>Establishment</Th><Th className="w-[116px] hidden lg:table-cell">Type</Th><Th className="hidden lg:table-cell">Barangay</Th>
                <Th className="w-[118px] hidden xl:table-cell">Issued</Th><Th className="w-[118px] hidden xl:table-cell">Valid until</Th><Th className="w-[78px] text-center">Status</Th><Th className="w-[112px]">Health cards</Th></tr></thead>
              <tbody>{r.rows.map((x) => (
                <ClickRow key={x.permit_id} label={`Open ${x.business_name}`} onOpen={() => navigate(`/permits/${x.establishment_id}`)}>
                  <Td onClick={(ev) => ev.stopPropagation()}><input type="checkbox" aria-label={`Select ${x.business_name}`} checked={sel.has(x.establishment_id)} onChange={() => toggle(x.establishment_id)} /></Td>
                  <Td className="hidden font-semibold md:table-cell">{x.permit_no}</Td><Td title={x.business_name} className="font-semibold text-ink">{x.business_name}</Td>
                  <Td className="hidden lg:table-cell"><ClassBadge value={x.classification} /></Td><Td className="hidden lg:table-cell">{x.barangay}</Td>
                  <Td className="hidden xl:table-cell">{fmtDate(x.issued_at)}</Td><Td className="hidden xl:table-cell">{fmtDate(x.expires_at)}</Td>
                  <Td className="text-center"><StatusDot status={x.status} /></Td><Td>{x.health_cards} of {x.employees}</Td>
                </ClickRow>))}</tbody>
            </table>
          </Card>
        </>)}
    </>
  );
}
