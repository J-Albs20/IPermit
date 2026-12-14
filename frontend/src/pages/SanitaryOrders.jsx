import { useCallback, useEffect, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { Plus, Search } from 'lucide-react';
import api, { errorMessage } from '../lib/api';
import { useMeta } from '../context/MetaContext';
import { Button, Card, ClickRow, Empty, Input, PageHeader, Pagination, RowMenu, Td, Th, useToast } from '../components/ui';
import { fmtDate, ordinal } from '../lib/format';
import { printOrder } from '../lib/printActions';
import { TableSkeleton } from '../components/Skeletons';

export default function SanitaryOrders() {
  const { meta } = useMeta();
  const toast = useToast();
  const navigate = useNavigate();
  const [q, setQ] = useState('');
  const [term, setTerm] = useState('');
  const [pageNo, setPageNo] = useState(1);
  const [page, setPage] = useState(null);
  const [loading, setLoading] = useState(true);

  useEffect(() => { const t = setTimeout(() => { setTerm(q); setPageNo(1); }, 350); return () => clearTimeout(t); }, [q]);
  const load = useCallback(() => {
    setLoading(true);
    api.get('/sanitary-orders', { params: { q: term || undefined, page: pageNo } }).then((r) => setPage(r.data)).catch((e) => toast(errorMessage(e), 'error')).finally(() => setLoading(false));
  }, [term, pageNo, toast]);
  useEffect(load, [load]);
  const rows = page?.data || [];

  return (
    <>
      <PageHeader title="Sanitary orders" subtitle="Orders issued after an inspection (1st, 2nd and 3rd orders)." actions={<Button icon={Plus} onClick={() => navigate('/orders/new')}>New sanitary order</Button>} />
      <Card bodyClass="p-0">
        <div className="border-b border-line p-3"><div className="relative max-w-sm"><Search size={15} className="absolute left-3 top-3 text-muted" /><Input className="pl-9" placeholder="Search business or owner" value={q} onChange={(e) => setQ(e.target.value)} aria-label="Search" /></div></div>
        {loading ? <TableSkeleton cols={5} rows={8} trail /> : rows.length === 0 ? <Empty>No sanitary orders yet.</Empty> : (
          <table>
            <thead><tr>
              <Th className="w-24">Order</Th><Th>Establishment</Th>
              <Th className="w-[200px] hidden md:table-cell">Date of inspection</Th>
              <Th className="w-[130px] hidden sm:table-cell">Date of process</Th>
              <Th className="hidden xl:table-cell">Head inspector</Th>
              <Th className="w-12"><span className="sr-only">Actions</span></Th>
            </tr></thead>
            <tbody>{rows.map((o) => (
              <ClickRow key={o.id} label={`Open sanitary order of ${o.establishment?.business_name}`} onOpen={() => navigate(`/orders/${o.id}/edit`)}>
                <Td className="font-semibold">{ordinal(o.sequence)}</Td>
                <Td title={o.establishment?.business_name} className="font-semibold text-ink">{o.establishment?.business_name}</Td>
                <Td className="hidden md:table-cell">{fmtDate(o.inspected_on)}{o.reinspected_on ? ` and ${fmtDate(o.reinspected_on)}` : ''}</Td>
                <Td className="hidden sm:table-cell">{fmtDate(o.processed_on)}</Td>
                <Td className="hidden xl:table-cell">{o.head_inspector?.full_name || '—'}</Td>
                <Td className="!px-1 text-right"><RowMenu label={`Actions for the order of ${o.establishment?.business_name}`} items={[
                  { label: 'Open', onClick: () => navigate(`/orders/${o.id}/edit`) },
                  { label: 'Print', onClick: () => printOrder(toast, meta, o) }]} /></Td>
              </ClickRow>))}</tbody>
          </table>)}
        <Pagination page={page} onPage={setPageNo} />
      </Card>
    </>
  );
}
