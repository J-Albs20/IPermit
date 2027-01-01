import { useCallback, useEffect, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { Plus, Printer, Search } from 'lucide-react';
import api, { errorMessage } from '../lib/api';
import { DeletedEstablishments } from '../components/SoftDelete';
import { useMeta } from '../context/MetaContext';
import { Button, Card, ClassBadge, ClickRow, Empty, Input, Menu, PageHeader, Pagination, RowMenu, Select, StatusDot, StatusLegend, Td, Th, useToast } from '../components/ui';
import { fmtDate } from '../lib/format';
import { printHealthCards, printPermits } from '../lib/printActions';
import { TableSkeleton } from '../components/Skeletons';

export default function Permits() {
  const { meta } = useMeta();
  const toast = useToast();
  const navigate = useNavigate();
  const [f, setF] = useState({ q: '', year: '', classification: '', barangay: '', status: '' });
  const [q, setQ] = useState('');
  const [pageNo, setPageNo] = useState(1);
  const [page, setPage] = useState(null);
  const [loading, setLoading] = useState(true);
  const [sel, setSel] = useState(new Set());

  useEffect(() => {
    const t = setTimeout(() => { setF((x) => ({ ...x, q })); setPageNo(1); }, 350);
    return () => clearTimeout(t);
  }, [q]);

  const load = useCallback(() => {
    setLoading(true);
    const params = Object.fromEntries(Object.entries(f).filter(([, v]) => v));
    api.get('/establishments', { params: { ...params, page: pageNo } })
      .then((r) => setPage(r.data))
      .catch((e) => toast(errorMessage(e), 'error'))
      .finally(() => setLoading(false));
  }, [f, pageNo, toast]);
  useEffect(load, [load]);

  const set = (k) => (e) => { setF((x) => ({ ...x, [k]: e.target.value })); setPageNo(1); setSel(new Set()); };
  const rows = page?.data || [];
  const toggle = (id) => setSel((s) => { const n = new Set(s); n.has(id) ? n.delete(id) : n.add(id); return n; });
  const allOnPage = rows.length > 0 && rows.every((r) => sel.has(r.id));
  const ids = [...sel];

  const selectAllMatching = async () => {
    const params = Object.fromEntries(Object.entries(f).filter(([, v]) => v));
    const { data } = await api.get('/establishments', { params: { ...params, per_page: 'all' } });
    setSel(new Set(data.data.map((e) => e.id)));
  };

  return (
    <>
      <PageHeader
        title="Sanitary permits"
        subtitle="One line per establishment, showing its latest sanitary permit."
        actions={
          <>
            <DeletedEstablishments />
            <Menu label={`Batch printing${ids.length ? ` (${ids.length})` : ''}`} icon={Printer} disabled={!ids.length} size="md"
              items={[
                { label: 'Sanitary permits', onClick: () => printPermits(toast, meta, ids, f.year) },
                { label: 'Health cards', onClick: () => printHealthCards(toast, meta, { establishmentIds: ids }) },
              ]} />
            <Button icon={Plus} onClick={() => navigate('/permits/new')}>New sanitary permit</Button>
          </>
        }
      />
      <Card bodyClass="p-0">
        <div className="grid gap-2 border-b border-line p-3 sm:grid-cols-2 lg:grid-cols-6">
          <div className="relative lg:col-span-2">
            <Search size={15} className="absolute left-3 top-3 text-muted" />
            <Input className="pl-9" placeholder="Search business, owner, entity no or permit no" value={q} onChange={(e) => setQ(e.target.value)} aria-label="Search" />
          </div>
          <Select value={f.year} onChange={set('year')} aria-label="Year"><option value="">Latest permit</option>{meta?.years.map((y) => <option key={y} value={y}>{y}</option>)}</Select>
          <Select value={f.classification} onChange={set('classification')} aria-label="Type"><option value="">Food and non-food</option><option value="food">Food</option><option value="non_food">Non-food</option></Select>
          <Select value={f.status} onChange={set('status')} aria-label="Status"><option value="">Any status</option><option>Active</option><option>Expiring</option><option>Expired</option></Select>
          <Select value={f.barangay} onChange={set('barangay')} aria-label="Barangay"><option value="">All barangays</option>{meta?.barangays.map((b) => <option key={b}>{b}</option>)}</Select>
        </div>
        {sel.size > 0 && (
          <div className="flex items-center gap-3 bg-brand-light px-4 py-2 text-[13px]">
            <span>{sel.size} selected</span>
            {page && sel.size < page.total && <button className="font-semibold text-brand underline" onClick={selectAllMatching}>Select all {page.total} matching</button>}
            <button className="text-muted underline" onClick={() => setSel(new Set())}>Clear</button>
          </div>
        )}
        {loading ? <TableSkeleton cols={7} rows={8} lead trail /> : rows.length === 0 ? <Empty>No sanitary permits match.</Empty> : (
          <>
            <div className="flex justify-end border-b border-line px-4 py-2"><StatusLegend /></div>
            <table>
              <thead><tr>
                <Th className="w-11"><input type="checkbox" aria-label="Select page" checked={allOnPage} onChange={() => setSel((s) => { const n = new Set(s); rows.forEach((r) => (allOnPage ? n.delete(r.id) : n.add(r.id))); return n; })} /></Th>
                <Th className="w-[118px] hidden sm:table-cell">Date issued</Th>
                <Th className="w-[150px] hidden md:table-cell">Permit no.</Th>
                <Th className="w-[130px] hidden 2xl:table-cell">Entity no.</Th>
                <Th>Business name</Th>
                <Th className="hidden xl:table-cell">Nature of business</Th>
                <Th className="w-[116px] hidden lg:table-cell">Type</Th>
                <Th className="hidden lg:table-cell">Street and barangay</Th>
                <Th className="w-[78px] text-center">Status</Th>
                <Th className="w-12"><span className="sr-only">Actions</span></Th>
              </tr></thead>
              <tbody>
                {rows.map((e) => (
                  <ClickRow key={e.id} label={`Open ${e.business_name}`} onOpen={() => navigate(`/permits/${e.id}`)}>
                    <Td onClick={(ev) => ev.stopPropagation()}><input type="checkbox" aria-label={`Select ${e.business_name}`} checked={sel.has(e.id)} onChange={() => toggle(e.id)} /></Td>
                    <Td className="hidden sm:table-cell">{fmtDate(e.permit?.issued_at)}</Td>
                    <Td className="hidden font-semibold md:table-cell">{e.permit?.permit_no}</Td>
                    <Td className="hidden 2xl:table-cell">{e.entity_no}</Td>
                    <Td title={e.business_name} className="font-semibold text-ink">{e.business_name}</Td>
                    <Td className="hidden xl:table-cell" title={e.nature_of_business}>{e.nature_of_business || '—'}</Td>
                    <Td className="hidden lg:table-cell"><ClassBadge value={e.classification} /></Td>
                    <Td className="hidden lg:table-cell" title={e.full_address}>{[e.street, e.barangay].filter(Boolean).join(', ') || '—'}</Td>
                    <Td className="text-center"><StatusDot status={e.permit?.status} /></Td>
                    <Td className="!px-1 text-right">
                      <RowMenu label={`Actions for ${e.business_name}`} items={[
                        { label: 'View', onClick: () => navigate(`/permits/${e.id}`) },
                        { label: 'Print sanitary permit', onClick: () => printPermits(toast, meta, [e.id], f.year) },
                        { label: 'Print health cards', onClick: () => printHealthCards(toast, meta, { establishmentIds: [e.id] }), disabled: !e.employees_count },
                      ]} />
                    </Td>
                  </ClickRow>
                ))}
              </tbody>
            </table>
          </>
        )}
        <Pagination page={page} onPage={setPageNo} />
      </Card>
    </>
  );
}
