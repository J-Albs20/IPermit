import { useEffect, useMemo, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { Pencil } from 'lucide-react';
import api, { errorMessage } from '../lib/api';
import { useMeta } from '../context/MetaContext';
import { Button, Modal, StatusBadge, useToast } from './ui';
import PrintMenu from './PrintMenu';
import { buildDocument, healthCardPreview } from '../lib/print';
import { printHealthCards } from '../lib/printActions';
import { fmtDate } from '../lib/format';
import { ModalSkeleton } from './Skeletons';

const Row = ({ label, children }) => (
  <div className="grid grid-cols-[8.5rem_1fr] gap-3 border-t border-line py-2 first:border-t-0">
    <dt className="text-[13.5px] text-muted">{label}</dt>
    <dd className="min-w-0 break-words text-[14.5px]">{children || '—'}</dd>
  </div>
);

/**
 * One health certificate: its information next to the certificate as it prints.
 *   cardId   an issued certificate
 *   employee an establishment employee who has no certificate yet (shows an "Issue" button)
 */
export default function HealthCardModal({ cardId, employee, establishmentId, onClose, onChanged }) {
  const { meta } = useMeta();
  const toast = useToast();
  const navigate = useNavigate();
  const [doc, setDoc] = useState(null);
  const [loading, setLoading] = useState(!!cardId);
  const [issuing, setIssuing] = useState(false);

  useEffect(() => {
    if (!cardId) return;
    api.get(`/health-cards/${cardId}`).then((r) => setDoc(r.data)).catch((e) => toast(errorMessage(e), 'error')).finally(() => setLoading(false));
  }, [cardId, toast]);

  const preview = useMemo(() => (doc && meta ? buildDocument('Health certificate', healthCardPreview(doc, meta.office)) : ''), [doc, meta]);

  const issue = async () => {
    setIssuing(true);
    try {
      const { data } = await api.post(`/establishments/${establishmentId}/employees/${employee.id}/health-card`);
      setDoc(data);
      toast(`Health certificate ${data.card.hc_no} issued.`);
      onChanged?.();
    } catch (e) { toast(errorMessage(e), 'error'); } finally { setIssuing(false); }
  };

  const p = doc?.person;
  return (
    <Modal wide title={doc ? `Health certificate ${doc.card.hc_no}` : 'Health certificate'} onClose={onClose}
      footer={<>
        <Button variant="secondary" onClick={onClose}>Close</Button>
        {doc && <Button variant="secondary" icon={Pencil} onClick={() => navigate(`/health-cards/${doc.card.id}/edit`)}>Edit details</Button>}
        {doc && <PrintMenu up onPrint={(side) => printHealthCards(toast, meta, { cardIds: [doc.card.id], side })} />}
      </>}>
      {loading || !meta ? <ModalSkeleton /> : !doc ? (
        <div>
          <dl className="mb-4">
            <Row label="Name">{employee?.full_name}</Row><Row label="Entity no.">{employee?.entity_no}</Row><Row label="Occupation">{employee?.occupation}</Row>
          </dl>
          <p className="mb-3 rounded-md border border-line bg-bg px-4 py-3 text-[14px] text-muted">This employee has no health certificate for {new Date().getFullYear()} yet.</p>
          <Button loading={issuing} onClick={issue}>Issue health certificate</Button>
        </div>
      ) : (
        <div className="grid gap-6 md:grid-cols-[minmax(0,1fr)_374px]">
          <div>
            <dl>
              <Row label="Reg. no.">{doc.card.hc_no}</Row>
              <Row label="Name">{p.full_name}</Row>
              <Row label="Entity no.">{p.entity_no}</Row>
              <Row label="Occupation">{p.occupation}</Row>
              <Row label="Age">{p.age != null ? String(p.age) : ''}</Row>
              <Row label="Sex">{p.sex}</Row>
              <Row label="Nationality">{p.nationality}</Row>
              <Row label="Place of work">{[doc.place_of_work, doc.address].filter(Boolean).join(', ')}</Row>
              <Row label="Date of issuance">{fmtDate(doc.card.issued_at)}</Row>
              <Row label="Date of expiration">{fmtDate(doc.card.expires_at)}</Row>
              <Row label="Status"><StatusBadge status={doc.card.status} /></Row>
              <Row label="Sanitary inspector">{doc.inspector?.full_name}</Row>
              <Row label="City health officer">{doc.physician?.full_name}</Row>
            </dl>
          </div>
          <div>
            <p className="mb-1.5 text-[13.5px] font-medium">Certificate</p>
            <iframe title="Health certificate preview" srcDoc={preview} className="h-[470px] w-[374px] max-w-full rounded-md border border-line bg-white" />
          </div>
        </div>
      )}
    </Modal>
  );
}
