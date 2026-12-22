import { useEffect, useMemo, useState } from 'react';
import { useLocation, useNavigate, useParams } from 'react-router-dom';
import { ArrowLeft, Pencil, Trash2 } from 'lucide-react';
import api, { errorMessage } from '../lib/api';
import { useAuth } from '../context/AuthContext';
import { useMeta } from '../context/MetaContext';
import { Button, Card, ClickRow, Confirm, Empty, StatusBadge, StatusDot, Td, Th, useToast } from '../components/ui';
import PrintMenu from '../components/PrintMenu';
import { buildDocument, healthCardPreview } from '../lib/print';
import { printHealthCards } from '../lib/printActions';
import { fmtDate } from '../lib/format';
import { DetailSkeleton } from '../components/Skeletons';

const TABS = ['Certificate', 'History'];

const Row = ({ label, children }) => (
  <div className="grid grid-cols-[9rem_1fr] gap-3 border-t border-line py-2.5 first:border-t-0">
    <dt className="text-[13.5px] text-muted">{label}</dt>
    <dd className="min-w-0 break-words text-[14.5px]">{children || '—'}</dd>
  </div>
);

export default function HealthCardDetails() {
  const { id } = useParams();
  const { meta } = useMeta();
  const { isAdmin } = useAuth();
  const toast = useToast();
  const navigate = useNavigate();
  const location = useLocation();
  const [doc, setDoc] = useState(null);
  const [history, setHistory] = useState([]);
  const [tab, setTab] = useState('Certificate');
  const [confirmDelete, setConfirmDelete] = useState(false);

  // Came from an establishment? Then "back" returns there.
  const back = location.state?.back || { to: '/health-cards', label: 'Health certificates' };

  useEffect(() => {
    setDoc(null); setTab('Certificate');
    api.get(`/health-cards/${id}`).then(({ data }) => {
      setDoc(data);
      if (data.person.entity_no) {
        api.get('/health-cards', { params: { entity_no: data.person.entity_no, per_page: 'all' } }).then((r) => setHistory(r.data.data));
      } else setHistory([]);
    }).catch((e) => toast(errorMessage(e), 'error'));
  }, [id, toast]);

  const preview = useMemo(() => (doc && meta ? buildDocument('Health certificate', healthCardPreview(doc, meta.office)) : ''), [doc, meta]);

  if (!doc || !meta) return <DetailSkeleton />;
  const p = doc.person;

  return (
    <>
      <button onClick={() => navigate(back.to)} className="mb-3 flex items-center gap-1.5 text-[13px] font-semibold text-brand hover:underline"><ArrowLeft size={15} /> {back.label}</button>

      <div className="mb-6 border-b border-line pb-6">
        <div className="flex flex-wrap items-start justify-between gap-4">
          <div className="min-w-0">
            <div className="flex flex-wrap items-center gap-3"><h1 className="text-[30px]">{p.full_name}</h1><StatusBadge status={doc.card.status} /></div>
            <p className="mt-1 text-[14px] text-muted">Reg. no. {doc.card.hc_no}{p.entity_no ? `, entity no. ${p.entity_no}` : ''}</p>
            <dl className="mt-2 grid gap-x-8 gap-y-1 text-[13.5px] sm:grid-cols-2">
              <div><dt className="inline font-semibold">Occupation: </dt><dd className="inline">{p.occupation || '—'}</dd></div>
              <div><dt className="inline font-semibold">Valid until: </dt><dd className="inline">{fmtDate(doc.card.expires_at)}</dd></div>
              <div className="sm:col-span-2"><dt className="inline font-semibold">Place of work: </dt><dd className="inline">{[doc.place_of_work, doc.address].filter(Boolean).join(', ') || 'No establishment'}</dd></div>
            </dl>
          </div>
          <div className="flex flex-wrap gap-2">
            <Button variant="secondary" icon={Pencil} onClick={() => navigate(`/health-cards/${id}/edit`)}>Edit</Button>
            {isAdmin && <Button variant="danger" icon={Trash2} onClick={() => setConfirmDelete(true)}>Delete</Button>}
            <PrintMenu onPrint={(side) => printHealthCards(toast, meta, { cardIds: [doc.card.id], side })} />
          </div>
        </div>
      </div>

      <div className="mb-4 flex gap-1 border-b border-line" role="tablist">
        {TABS.map((t) => (
          <button key={t} role="tab" aria-selected={tab === t} onClick={() => setTab(t)}
            className={`-mb-px border-b-[3px] px-4 py-2.5 text-[14.5px] font-medium ${tab === t ? 'border-brand text-ink' : 'border-transparent text-muted hover:text-ink'}`}>{t}</button>
        ))}
      </div>

      {tab === 'Certificate' && (
        <div className="grid gap-8 lg:grid-cols-[minmax(0,1fr)_380px]">
          <Card title="Information">
            {p.photo && <img src={p.photo} alt="ID photo" className="mb-4 h-28 w-28 rounded-md border border-line object-cover" />}
            <dl>
              <Row label="Reg. no.">{doc.card.hc_no}</Row>
              <Row label="Name">{p.full_name}</Row>
              <Row label="Entity no.">{p.entity_no}</Row>
              <Row label="Occupation">{p.occupation}</Row>
              <Row label="Age">{p.age != null ? String(p.age) : ''}</Row>
              <Row label="Sex">{p.sex}</Row>
              <Row label="Nationality">{p.nationality}</Row>
              <Row label="Place of work">{doc.address}</Row>
              <Row label="Address of work">{doc.address}</Row>
              <Row label="Date of issuance">{fmtDate(doc.card.issued_at)}</Row>
              <Row label="Date of expiration">{fmtDate(doc.card.expires_at)}</Row>
              <Row label="Sanitary inspector">{doc.inspector?.full_name}</Row>
              <Row label="City health officer">{doc.physician?.full_name}</Row>
            </dl>
          </Card>
          <section>
            <header className="mb-2.5"><h2 className="text-[18px]">Certificate</h2></header>
            <iframe title="Health certificate preview" srcDoc={preview} className="h-[470px] w-[374px] max-w-full rounded-md border border-line bg-white" />
          </section>
        </div>
      )}

      {tab === 'History' && (
        <Card title="Certificates of this person" bodyClass="p-0">
          {history.length === 0 ? <Empty>{p.entity_no ? 'No other certificates.' : 'Certificates are matched by entity number, and this one has none.'}</Empty> : (
            <table>
              <thead><tr><Th className="w-[80px]">Year</Th><Th className="w-[150px]">Reg. no.</Th><Th className="hidden sm:table-cell">Place of work</Th><Th className="w-[118px] hidden md:table-cell">Issued</Th><Th className="w-[118px]">Valid until</Th><Th className="w-[78px] text-center">Status</Th></tr></thead>
              <tbody>{history.map((c) => (
                <ClickRow key={c.id} label={`Open certificate ${c.hc_no}`} onOpen={() => navigate(`/health-cards/${c.id}`, { state: location.state })}>
                  <Td className="font-semibold">{c.year}{String(c.id) === String(id) ? ' (this)' : ''}</Td><Td>{c.hc_no}</Td><Td className="hidden sm:table-cell">{c.place_work || '—'}</Td>
                  <Td className="hidden md:table-cell">{fmtDate(c.issued_at)}</Td><Td>{fmtDate(c.expires_at)}</Td><Td className="text-center"><StatusDot status={c.status} /></Td>
                </ClickRow>))}</tbody>
            </table>)}
        </Card>
      )}

      {confirmDelete && <Confirm title="Delete health certificate" message={`Delete certificate ${doc.card.hc_no} of ${p.full_name}? This cannot be undone.`} onClose={() => setConfirmDelete(false)}
        onConfirm={async () => { await api.delete(`/health-cards/${id}`); toast('Health certificate deleted.'); navigate('/health-cards'); }} />}
    </>
  );
}
