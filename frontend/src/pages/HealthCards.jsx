import { useCallback, useEffect, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { Plus, Search } from 'lucide-react';
import api, { errorMessage } from '../lib/api';
import { useAuth } from '../context/AuthContext';
import { useMeta } from '../context/MetaContext';
import { Button, Card, ClickRow, Confirm, Empty, Input, PageHeader, Pagination, RowMenu, Select, StatusDot, StatusLegend, Td, Th, useToast } from '../components/ui';
import PrintMenu from '../components/PrintMenu';
import { fmtDate } from '../lib/format';
import { printHealthCards } from '../lib/printActions';
import { TableSkeleton } from '../components/Skeletons';

export default function HealthCards() {
  const { meta } = useMeta();
  const { isAdmin } = useAuth();
  const toast = useToast();
  const navigate = useNavigate();
  const [f, setF] = useState({ q: '', year: '', affiliation: '', status: '' });
  const [q, setQ] = useState('');
  const [pageNo, setPageNo] = useState(1);
  const [page, setPage] = useState(null);
  const [loading, setLoading] = useState(true);
  const [sel, setSel] = useState(new Set());
  const [del, setDel] = useState(null);

  useEffect(() => { const t = setTimeout(() => { setF((x) => ({ ...x, q })); setPageNo(1); }, 350); return () => clearTimeout(t); }, [q]);

  const load = useCallback(() => {
    setLoading(true);
    const params = Object.fromEntries(Object.entries(f).filter(([, v]) => v));
    api.get('/health-cards', { params: { ...params, page: pageNo } }).then((r) => setPage(r.data)).catch((e) => toast(errorMessage(e), 'error')).finally(() => setLoading(false));
  }, [f, pageNo, toast]);
  useEffect(load, [load]);

  const set = (k) => (e) => { setF((x) => ({ ...x, [k]: e.target.value })); setPageNo(1); setSel(new Set()); };
  const rows = page?.data || [];
  const ids = [...sel];
  const toggle = (id) => setSel((s) => { const n = new Set(s); n.has(id) ? n.delete(id) : n.add(id); return n; });
  const allOnPage = rows.length > 0 && rows.every((r) => sel.has(r.id));

  return (
    <>
      <PageHeader title="Health certificates" subtitle="Issued to any person. An establishment is optional."
        actions={<>
          <PrintMenu variant="secondary" disabled={!ids.length} label={`Print selected${ids.length ? ` (${ids.length})` : ''}`} onPrint={(side) => printHealthCards(toast, meta, { cardIds: ids, side })} />
          <Button icon={Plus} onClick={() => navigate('/health-cards/new')}>New health certificate</Button></>} />
      <Card bodyClass="p-0">
        <div className="grid gap-2 border-b border-line p-3 sm:grid-cols-2 lg:grid-cols-5">
          <div className="relative lg:col-span-2"><Search size={15} className="absolute left-3 top-3 text-muted" /><Input className="pl-9" placeholder="Search name, reg. no., entity no. or place of work" value={q} onChange={(e) => setQ(e.target.value)} aria-label="Search" /></div>
          <Select value={f.year} onChange={set('year')} aria-label="Year"><option value="">All years</option>{meta?.years.map((y) => <option key={y} value={y}>{y}</option>)}</Select>
          <Select value={f.affiliation} onChange={set('affiliation')} aria-label="Establishment"><option value="">With or without establishment</option><option value="with">With an establishment</option><option value="without">No establishment</option></Select>
          <Select value={f.status} onChange={set('status')} aria-label="Status"><option value="">Any status</option><option>Active</option><option>Expiring</option><option>Expired</option></Select>
        </div>
        {loading ? <TableSkeleton cols={7} rows={8} lead trail /> : rows.length === 0 ? <Empty>No health certificates match.</Empty> : (
          <>
            <div className="flex justify-end border-b border-line px-4 py-2"><StatusLegend /></div>
            <table>
              <thead><tr>
                <Th className="w-11"><input type="checkbox" aria-label="Select page" checked={allOnPage} onChange={() => setSel((s) => { const n = new Set(s); rows.forEach((r) => (allOnPage ? n.delete(r.id) : n.add(r.id))); return n; })} /></Th>
                <Th className="w-[150px] hidden sm:table-cell">Reg. no.</Th>
                <Th>Name</Th>
                <Th className="hidden md:table-cell">Occupation</Th>
                <Th className="hidden lg:table-cell">Place of work</Th>
                <Th className="w-[118px] hidden xl:table-cell">Issued</Th>
                <Th className="w-[118px] hidden md:table-cell">Valid until</Th>
                <Th className="w-[78px] text-center">Status</Th>
                <Th className="w-12"><span className="sr-only">Actions</span></Th>
              </tr></thead>
              <tbody>{rows.map((c) => (
                <ClickRow key={c.id} label={`Open health certificate of ${c.full_name}`} onOpen={() => navigate(`/health-cards/${c.id}`)}>
                  <Td onClick={(ev) => ev.stopPropagation()}><input type="checkbox" aria-label={`Select ${c.full_name}`} checked={sel.has(c.id)} onChange={() => toggle(c.id)} /></Td>
                  <Td className="hidden font-semibold sm:table-cell">{c.hc_no}</Td>
                  <Td title={c.full_name} className="font-semibold text-ink">{c.full_name}</Td>
                  <Td className="hidden md:table-cell">{c.occupation || '—'}</Td>
                  <Td className="hidden lg:table-cell" title={c.place_work}>{c.place_work || <span className="text-muted">No establishment</span>}</Td>
                  <Td className="hidden xl:table-cell">{fmtDate(c.issued_at)}</Td>
                  <Td className="hidden md:table-cell">{fmtDate(c.expires_at)}</Td>
                  <Td className="text-center"><StatusDot status={c.status} /></Td>
                  <Td className="!px-1 text-right"><RowMenu label={`Actions for ${c.full_name}`} items={[
                    { label: 'View', onClick: () => navigate(`/health-cards/${c.id}`) },
                    { label: 'Print front', onClick: () => printHealthCards(toast, meta, { cardIds: [c.id] }) },
                    { label: 'Print back', onClick: () => printHealthCards(toast, meta, { cardIds: [c.id], side: 'back' }) },
                    { label: 'Print both sides', onClick: () => printHealthCards(toast, meta, { cardIds: [c.id], side: 'both' }) },
                    { label: 'Edit details', onClick: () => navigate(`/health-cards/${c.id}/edit`) },
                    isAdmin && { label: 'Delete', danger: true, onClick: () => setDel(c) }]} /></Td>
                </ClickRow>))}</tbody>
            </table>
          </>)}
        <Pagination page={page} onPage={setPageNo} />
      </Card>
      {del && <Confirm title="Delete health certificate" message={`Delete certificate ${del.hc_no} of ${del.full_name}? This cannot be undone.`} onClose={() => setDel(null)}
        onConfirm={async () => { await api.delete(`/health-cards/${del.id}`); setDel(null); toast('Health certificate deleted.'); load(); }} />}
    </>
  );
}
