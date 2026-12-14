import { useCallback, useEffect, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { CalendarPlus, Plus, Printer, Search } from 'lucide-react';
import api, { errorMessage } from '../lib/api';
import { useMeta } from '../context/MetaContext';
import { Button, Card, ClassBadge, ClickRow, Empty, Input, PageHeader, Pagination, RowMenu, Select, StandardBadge, Td, Th, useToast } from '../components/ui';
import InspectionModal from '../components/InspectionModal';
import ScheduleModal from '../components/ScheduleModal';
import { fmtDate } from '../lib/format';
import { printInspectionForm, printInspectionLog } from '../lib/printActions';
import { TableSkeleton } from '../components/Skeletons';

export default function Inspections() {
  const { meta } = useMeta();
  const toast = useToast();
  const navigate = useNavigate();
  const [f, setF] = useState({ q: '', from: '', to: '', classification: '', standard: '', status: '' });
  const [q, setQ] = useState('');
  const [pageNo, setPageNo] = useState(1);
  const [page, setPage] = useState(null);
  const [loading, setLoading] = useState(true);
  const [open, setOpen] = useState(null); // the inspection shown in the popup
  const [scheduling, setScheduling] = useState(false);

  useEffect(() => { const t = setTimeout(() => { setF((x) => ({ ...x, q })); setPageNo(1); }, 350); return () => clearTimeout(t); }, [q]);
  const params = Object.fromEntries(Object.entries(f).filter(([, v]) => v));

  const load = useCallback(() => {
    setLoading(true);
    api.get('/inspections', { params: { ...params, page: pageNo } }).then((r) => setPage(r.data)).catch((e) => toast(errorMessage(e), 'error')).finally(() => setLoading(false));
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [f, pageNo, toast]);
  useEffect(load, [load]);

  const set = (k) => (e) => { setF((x) => ({ ...x, [k]: e.target.value })); setPageNo(1); };
  const rows = page?.data || [];
  const rangeLabel = f.from || f.to ? `${f.from ? fmtDate(f.from) : 'Start'} to ${f.to ? fmtDate(f.to) : 'today'}` : 'All inspections';

  return (
    <>
      <PageHeader title="Inspections" subtitle="Food establishments are scored on the 20-item checklist; non-food are logged with their violations."
        actions={<><Button variant="secondary" icon={Printer} onClick={() => printInspectionLog(toast, meta, { ...params, status: 'completed' }, rangeLabel)}>Print inspection report</Button>
          <Button variant="secondary" icon={CalendarPlus} onClick={() => setScheduling(true)}>Schedule inspection</Button>
          <Button icon={Plus} onClick={() => navigate('/inspections/new')}>New inspection</Button></>} />
      <Card bodyClass="p-0">
        <div className="grid gap-2 border-b border-line p-3 sm:grid-cols-2 lg:grid-cols-6">
          <div className="relative"><Search size={15} className="absolute left-3 top-3 text-muted" /><Input className="pl-9" placeholder="Search business or owner" value={q} onChange={(e) => setQ(e.target.value)} aria-label="Search" /></div>
          <Input type="date" value={f.from} onChange={set('from')} aria-label="From date" />
          <Input type="date" value={f.to} onChange={set('to')} aria-label="To date" />
          <Select value={f.classification} onChange={set('classification')} aria-label="Type"><option value="">Food and non-food</option><option value="food">Food</option><option value="non_food">Non-food</option></Select>
          <Select value={f.status} onChange={set('status')} aria-label="Progress"><option value="">Scheduled and done</option><option value="pending">Scheduled</option><option value="completed">Done</option></Select>
          <Select value={f.standard} onChange={set('standard')} aria-label="Standard"><option value="">Any rating</option>{meta?.standards.map((s) => <option key={s.label}>{s.label}</option>)}<option>{meta?.below_standard}</option></Select>
        </div>
        {loading ? <TableSkeleton cols={6} rows={8} trail /> : rows.length === 0 ? <Empty>No inspections found.</Empty> : (
          <table>
            <thead><tr>
              <Th className="w-[118px] hidden sm:table-cell">Date</Th>
              <Th>Establishment</Th>
              <Th className="hidden xl:table-cell">Owner</Th>
              <Th className="w-[116px] hidden md:table-cell">Type</Th>
              <Th className="w-[110px] hidden lg:table-cell">Personnel</Th>
              <Th className="w-[120px] hidden lg:table-cell">Certificates</Th>
              <Th className="w-[136px]">Result</Th>
              <Th className="hidden 2xl:table-cell">Inspector</Th>
              <Th className="w-12"><span className="sr-only">Actions</span></Th>
            </tr></thead>
            <tbody>{rows.map((i) => (
              <ClickRow key={i.id} label={`Open inspection of ${i.establishment?.business_name}`} onOpen={() => setOpen(i)}>
                <Td className="hidden sm:table-cell">{fmtDate(i.inspected_on)}</Td>
                <Td title={i.establishment?.business_name} className="font-semibold text-ink">{i.establishment?.business_name}</Td>
                <Td className="hidden xl:table-cell">{i.establishment?.owner_name || '—'}</Td>
                <Td className="hidden md:table-cell"><ClassBadge value={i.establishment?.classification} /></Td>
                <Td className="hidden lg:table-cell">{i.personnel_count}</Td>
                <Td className="hidden lg:table-cell">{i.certificate_count}</Td>
                <Td>{i.status === 'pending' ? <span className="inline-block rounded-sm border-[1.5px] border-brand px-2 py-px text-[12.5px] font-semibold text-brand">Scheduled</span> : <StandardBadge standard={i.standard} rating={i.rating} compact />}</Td>
                <Td className="hidden 2xl:table-cell">{i.inspector?.full_name || '—'}</Td>
                <Td className="!px-1 text-right">
                  <RowMenu label={`Actions for the inspection of ${i.establishment?.business_name}`} items={i.status === 'pending' ? [
                    { label: 'View details', onClick: () => setOpen(i) },
                  ] : [
                    { label: 'View details', onClick: () => setOpen(i) },
                    { label: 'Edit inspection', onClick: () => navigate(`/inspections/${i.id}/edit`) },
                    i.establishment?.classification === 'food' && { label: 'Print form', onClick: () => printInspectionForm(toast, meta, i) },
                    { label: 'Create sanitary order', onClick: () => navigate(`/orders/new?inspection=${i.id}`) },
                  ]} />
                </Td>
              </ClickRow>))}</tbody>
          </table>)}
        <Pagination page={page} onPage={setPageNo} />
      </Card>
      {open && <InspectionModal inspection={open} onClose={() => setOpen(null)} onChanged={load} />}
      {scheduling && <ScheduleModal onClose={() => setScheduling(false)} onSaved={() => { setScheduling(false); load(); }} />}
    </>
  );
}
