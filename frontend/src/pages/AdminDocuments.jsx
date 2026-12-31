import { useCallback, useEffect, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { Search } from 'lucide-react';
import api, { errorMessage } from '../lib/api';
import { Card, ClickRow, Confirm, Empty, Input, PageHeader, Pagination, RowMenu, StatusDot, Td, Th, useToast } from '../components/ui';
import { TableSkeleton } from '../components/Skeletons';
import { fmtDate, ordinal } from '../lib/format';

// One entry per kind of document. url: the list endpoint. edit(row): where the existing editor is. remove(row): the delete endpoint
// (admin only on the server). cols: [header, cell(row), className].
const KINDS = {
  permits: {
    label: 'Sanitary permits', url: '/establishments', empty: 'No sanitary permits found.',
    key: (e) => e.id,
    title: (e) => `${e.permit?.permit_no || 'permit'} of ${e.business_name}`,
    edit: (e) => `/permits/${e.id}`,
    remove: (e) => (e.permit?.id ? `/permits/${e.permit.id}` : null),
    cols: [
      ['Permit no.', (e) => e.permit?.permit_no || '—', 'w-[112px] sm:w-[150px] font-semibold'],
      ['Establishment', (e) => e.business_name, 'font-semibold text-ink'],
      ['Issued', (e) => (e.permit ? fmtDate(e.permit.issued_at) : '—'), 'w-[118px] hidden md:table-cell'],
      ['Expires', (e) => (e.permit ? fmtDate(e.permit.expires_at) : '—'), 'w-[118px] hidden md:table-cell'],
      ['Status', (e) => (e.permit ? <StatusDot status={e.permit.status} /> : '—'), 'w-[56px] sm:w-[80px] text-center'],
    ],
  },
  health_cards: {
    label: 'Health certificates', url: '/health-cards', empty: 'No health certificates found.',
    key: (c) => c.id,
    title: (c) => `${c.hc_no} of ${c.full_name}`,
    edit: (c) => `/health-cards/${c.id}/edit`,
    remove: (c) => `/health-cards/${c.id}`,
    cols: [
      ['Certificate no.', (c) => c.hc_no, 'w-[124px] sm:w-[170px] font-semibold'],
      ['Name', (c) => c.full_name, 'font-semibold text-ink'],
      ['Place of work', (c) => c.place_work || <span className="text-muted">No establishment</span>, 'hidden lg:table-cell'],
      ['Expires', (c) => fmtDate(c.expires_at), 'w-[118px] hidden md:table-cell'],
      ['Status', (c) => <StatusDot status={c.status} />, 'w-[56px] sm:w-[80px] text-center'],
    ],
  },
  inspections: {
    label: 'Inspections', url: '/inspections', empty: 'No inspections found.',
    key: (i) => i.id,
    title: (i) => `${i.inspection_no || i.id} of ${i.establishment?.business_name}`,
    edit: (i) => `/inspections/${i.id}/edit`,
    remove: (i) => `/inspections/${i.id}`,
    cols: [
      ['Inspection no.', (i) => i.inspection_no || i.id, 'w-[112px] sm:w-[150px] font-semibold'],
      ['Establishment', (i) => i.establishment?.business_name, 'font-semibold text-ink'],
      ['Date', (i) => fmtDate(i.inspected_on), 'w-[118px] hidden md:table-cell'],
      ['Progress', (i) => (i.status === 'pending' ? 'Scheduled' : 'Done'), 'w-[92px] sm:w-[110px]'],
    ],
  },
  orders: {
    label: 'Sanitary orders', url: '/sanitary-orders', empty: 'No sanitary orders found.',
    key: (o) => o.id,
    title: (o) => `the ${ordinal(o.sequence)} order of ${o.establishment?.business_name}`,
    edit: (o) => `/orders/${o.id}/edit`,
    remove: (o) => `/sanitary-orders/${o.id}`,
    cols: [
      ['Order', (o) => ordinal(o.sequence), 'w-[72px] sm:w-[90px] font-semibold'],
      ['Establishment', (o) => o.establishment?.business_name, 'font-semibold text-ink'],
      ['Date of process', (o) => fmtDate(o.processed_on), 'w-[150px] hidden sm:table-cell'],
      ['Head inspector', (o) => o.head_inspector?.full_name || '—', 'hidden xl:table-cell'],
    ],
  },
};

export default function AdminDocuments() {
  const toast = useToast();
  const navigate = useNavigate();
  const [kind, setKind] = useState('permits');
  const [q, setQ] = useState('');
  const [term, setTerm] = useState('');
  const [pageNo, setPageNo] = useState(1);
  const [page, setPage] = useState(null);
  const [loading, setLoading] = useState(true);
  const [del, setDel] = useState(null);
  const K = KINDS[kind];

  useEffect(() => { const t = setTimeout(() => { setTerm(q); setPageNo(1); }, 350); return () => clearTimeout(t); }, [q]);
  const load = useCallback(() => {
    setLoading(true);
    api.get(K.url, { params: { q: term || undefined, page: pageNo } }).then((r) => setPage(r.data)).catch((e) => toast(errorMessage(e), 'error')).finally(() => setLoading(false));
  }, [K.url, term, pageNo, toast]);
  useEffect(() => { load(); }, [load]);

  const switchKind = (k) => { setKind(k); setPage(null); setPageNo(1); setQ(''); setTerm(''); };
  const rows = page?.data || [];

  return (
    <>
      <PageHeader title="Document records" subtitle="Every sanitary permit, health certificate, inspection and sanitary order that was made. Open one to edit it, or delete it. To change how a document looks when printed, use Document formats." />
      <div role="tablist" aria-label="Kind of document" className="mb-4 flex flex-wrap gap-1 border-b border-line">
        {Object.entries(KINDS).map(([k, v]) => (
          <button key={k} type="button" role="tab" aria-selected={kind === k} onClick={() => switchKind(k)}
            className={`-mb-px border-b-2 px-4 py-2.5 text-[14px] font-semibold transition-colors ${kind === k ? 'border-brand text-brand' : 'border-transparent text-muted hover:text-ink'}`}>{v.label}</button>
        ))}
      </div>
      <Card bodyClass="p-0">
        <div className="border-b border-line p-3"><div className="relative max-w-sm"><Search size={15} className="absolute left-3 top-3 text-muted" /><Input className="pl-9" placeholder="Search" value={q} onChange={(e) => setQ(e.target.value)} aria-label="Search" /></div></div>
        {loading ? <TableSkeleton cols={K.cols.length + 1} rows={8} trail /> : rows.length === 0 ? <Empty>{K.empty}</Empty> : (
          <table>
            <thead><tr>{K.cols.map(([h, , c]) => <Th key={h} className={c.replace(/font-\S+|text-ink/g, '').trim()}>{h}</Th>)}<Th className="w-12"><span className="sr-only">Actions</span></Th></tr></thead>
            <tbody>{rows.map((r) => {
              const removeUrl = K.remove(r);
              return (
                <ClickRow key={K.key(r)} label={`Edit ${K.title(r)}`} onOpen={() => navigate(K.edit(r))}>
                  {K.cols.map(([h, cell, c]) => <Td key={h} className={c}>{cell(r)}</Td>)}
                  <Td className="!px-1 text-right"><RowMenu label={`Actions for ${K.title(r)}`} items={[
                    { label: 'Open and edit', onClick: () => navigate(K.edit(r)) },
                    { label: 'Delete', danger: true, disabled: !removeUrl, onClick: () => setDel({ url: removeUrl, title: K.title(r) }) },
                  ]} /></Td>
                </ClickRow>);
            })}</tbody>
          </table>)}
        <Pagination page={page} onPage={setPageNo} />
      </Card>
      {del && <Confirm title="Delete document" confirmLabel="Delete" message={`Delete ${del.title}? This cannot be undone.`} onClose={() => setDel(null)}
        onConfirm={async () => { try { await api.delete(del.url); toast('Deleted.'); load(); } catch (e) { toast(errorMessage(e), 'error'); } setDel(null); }} />}
    </>
  );
}
