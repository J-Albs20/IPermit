import { useEffect, useState } from 'react';
import { Printer } from 'lucide-react';
import { useNavigate } from 'react-router-dom';
import api, { errorMessage } from '../lib/api';
import { useMeta } from '../context/MetaContext';
import { Button, Card, ClickRow, Input, Menu, Modal, PageHeader, Select, Stat, StatusBadge, Td, Th, useToast } from '../components/ui';
import { CLASSIFICATION_LABEL, fmtDate, fmtLongDate, money, today } from '../lib/format';
import { printHealthCards, printLogbook, printPermitsByIds } from '../lib/printActions';
import { StatSkeleton, TableSkeleton } from '../components/Skeletons';

const TYPE_LABEL = { permit: 'Sanitary permit', health_card: 'Health card' };

export default function Reports() {
  const { meta } = useMeta();
  const toast = useToast();
  const [f, setF] = useState({ period: 'day', date: today(), month: today().slice(0, 7), barangay: '', type: '' });
  const [r, setR] = useState(null);
  const [open, setOpen] = useState(null);

  useEffect(() => {
    let stale = false; // a slower, older request must not overwrite a newer one
    setR(null);
    api.get('/reports/logbook', { params: Object.fromEntries(Object.entries(f).filter(([, v]) => v)) })
      .then((x) => !stale && setR(x.data))
      .catch((e) => !stale && toast(errorMessage(e), 'error'));
    return () => { stale = true; };
  }, [f, toast]);

  const set = (k) => (e) => setF((x) => ({ ...x, [k]: e.target.value }));
  // Changing the day or month goes back to all barangays: the list of barangays differs per period.
  const setPeriod = (k) => (e) => e.target.value && setF((x) => ({ ...x, [k]: e.target.value, barangay: '' }));

  const periodLabel = f.period === 'day'
    ? fmtLongDate(f.date)
    : new Date(`${f.month}-01T00:00:00`).toLocaleDateString('en-US', { month: 'long', year: 'numeric' });
  const rows = r?.rows || [];
  const permitIds = rows.filter((x) => x.type === 'permit').map((x) => x.number);
  const cardIds = rows.filter((x) => x.type === 'health_card').map((x) => x.number);

  return (
    <>
      <PageHeader title="Logbook" subtitle="Every sanitary permit and health card recorded, by day or by month, per barangay. Click an entry to see its details."
        actions={<>
          <Button icon={Printer} disabled={!rows.length || !meta} onClick={() => printLogbook(toast, meta, rows, periodLabel)}>Print logbook</Button>
          <Menu label="Print documents" icon={Printer} size="md" disabled={!rows.length || !meta} items={[
            { label: `Sanitary permits (${permitIds.length})`, disabled: !permitIds.length, onClick: () => printPermitsByIds(toast, meta, permitIds) },
            { label: `Health cards (${cardIds.length})`, disabled: !cardIds.length, onClick: () => printHealthCards(toast, meta, { cardIds }) }]} />
        </>} />

      <Card className="mb-4"><div className="grid gap-2 sm:grid-cols-2 lg:grid-cols-4">
        <Select value={f.period} onChange={setPeriod('period')} aria-label="Period"><option value="day">By day</option><option value="month">By month</option></Select>
        {f.period === 'day'
          ? <Input type="date" value={f.date} onChange={setPeriod('date')} aria-label="Date" />
          : <Input type="month" value={f.month} onChange={setPeriod('month')} aria-label="Month" />}
        <Select value={f.barangay} onChange={set('barangay')} aria-label="Barangay">
          <option value="">All barangays</option>
          {(r?.barangays || (f.barangay ? [f.barangay] : [])).map((b) => <option key={b}>{b}</option>)}
        </Select>
        <Select value={f.type} onChange={set('type')} aria-label="Document"><option value="">Permits and health cards</option><option value="permit">Sanitary permits</option><option value="health_card">Health cards</option></Select>
      </div></Card>

      {!r ? (
        <>
          <div className="mb-8 grid grid-cols-3 gap-5 sm:max-w-md"><StatSkeleton /><StatSkeleton /><StatSkeleton /></div>
          <Card bodyClass="p-0"><TableSkeleton cols={6} rows={6} /></Card>
        </>) : (
        <>
          <div className="mb-8 grid grid-cols-3 gap-5 sm:max-w-md">
            <Stat label="Entries" value={r.totals.entries} /><Stat label="Permits" value={r.totals.permits} /><Stat label="Health cards" value={r.totals.health_cards} />
          </div>
          <Card title={periodLabel} bodyClass="p-0">
            <table>
              <thead><tr>
                <Th className="w-[118px] hidden md:table-cell">Date</Th><Th className="w-[150px]">Document no.</Th><Th>Establishment / Person</Th>
                <Th className="w-[140px] hidden lg:table-cell">Document</Th><Th className="hidden lg:table-cell">Barangay</Th><Th className="hidden sm:table-cell">Recorded by</Th></tr></thead>
              <tbody>
                {rows.map((x) => (
                  <ClickRow key={x.number} label={`View ${x.number}`} onOpen={() => setOpen(x)}>
                    <Td className="hidden md:table-cell">{fmtDate(x.date)}</Td><Td className="font-semibold">{x.number}</Td>
                    <Td title={x.name} className="font-semibold text-ink">{x.name}</Td><Td className="hidden lg:table-cell">{TYPE_LABEL[x.type]}</Td>
                    <Td className="hidden lg:table-cell">{x.barangay}</Td><Td className="hidden sm:table-cell">{x.created_by_name || 'Not recorded'}</Td>
                  </ClickRow>))}
                {!rows.length && <tr><Td colSpan="6" className="text-center text-muted">Nothing recorded for this {f.period}.</Td></tr>}
              </tbody>
            </table>
          </Card>
        </>)}

      {open && <EntryModal entry={open} onClose={() => setOpen(null)} />}
    </>
  );
}

function EntryModal({ entry: x, onClose }) {
  const navigate = useNavigate();
  const permit = x.type === 'permit';
  const details = [
    ['Document no.', x.number],
    ['Date recorded', fmtDate(x.date)],
    ['Recorded by', x.created_by_name ? `${x.created_by_name} (${x.created_by})` : 'Not recorded'],
    [permit ? 'Establishment' : 'Name', x.name],
    [permit ? 'Owner' : 'Occupation', x.detail],
    ...(permit
      ? [['Type', CLASSIFICATION_LABEL[x.classification]]]
      : [['Age / Sex', [x.age, x.sex].filter((v) => v != null && v !== '').join(' / ')], ['Nationality', x.nationality], ['Place of work', x.establishment]]),
    ['Address', x.address],
    ['Barangay', x.barangay],
    ['Application', x.application_type],
    ['Valid until', fmtDate(x.expires_at)],
    ['Sanitary inspector', x.inspector],
    ['Physician', x.physician],
  ];

  return (
    <Modal title={`${TYPE_LABEL[x.type]} entry`} onClose={onClose} wide
      footer={<>
        <Button variant="secondary" onClick={onClose}>Close</Button>
        {(!permit || x.establishment_id) && (
          <Button onClick={() => navigate(permit ? `/permits/${x.establishment_id}` : `/health-cards/${x.number}`)}>Open record</Button>)}
      </>}>
      <div className="mb-4"><StatusBadge status={x.status} /></div>
      <dl className="grid gap-x-6 gap-y-3 sm:grid-cols-2">
        {details.map(([k, v]) => (
          <div key={k}><dt className="text-[12.5px] text-muted">{k}</dt><dd className="text-[14.5px] text-ink">{v || '—'}</dd></div>))}
      </dl>
      <h3 className="mb-1 mt-5 text-[15px] text-ink">Receipts</h3>
      {x.receipts.length
        ? x.receipts.map((o) => <p key={o.type} className="text-[14px] text-ink">{o.type}: {o.number}, {fmtDate(o.date)}, {money(o.amount)}</p>)
        : <p className="text-[14px] text-muted">No receipt recorded.</p>}
    </Modal>
  );
}
