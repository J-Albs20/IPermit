import { useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { CalendarClock, FileWarning, MapPin, Pencil, Printer } from 'lucide-react';
import api from '../lib/api';
import { Button, ClassBadge, Confirm, Modal } from './ui';
import ScheduleModal from './ScheduleModal';
import StandardScale from './StandardScale';
import { fmtDate } from '../lib/format';
import { useMeta } from '../context/MetaContext';
import { useToast } from './ui';
import { printInspectionForm } from '../lib/printActions';

const Row = ({ label, children }) => (
  <div className="grid grid-cols-[8.5rem_1fr] gap-3 border-t border-line py-2 first:border-t-0">
    <dt className="text-[13.5px] text-muted">{label}</dt>
    <dd className="min-w-0 break-words text-[14.5px]">{children || '—'}</dd>
  </div>
);

/** Everything recorded for one inspection. Opened by tapping a row. */
export default function InspectionModal({ inspection: i, onClose, onChanged }) {
  const navigate = useNavigate();
  const [sub, setSub] = useState(null); // 'reschedule' | 'cancel'
  const { meta } = useMeta();
  const toast = useToast();
  const e = i.establishment || {};
  const food = e.classification === 'food';
  const pending = i.status === 'pending';

  if (pending) {
    return (
      <>
        <Modal title={e.business_name || 'Scheduled inspection'} onClose={onClose}
          footer={<>
            <Button variant="secondary" onClick={onClose}>Close</Button>
            <Button variant="secondary" onClick={() => setSub('cancel')}>Cancel schedule</Button>
            <Button icon={CalendarClock} onClick={() => setSub('reschedule')}>Reschedule</Button>
          </>}>
          <div className="mb-4 flex flex-wrap items-center gap-2 text-[14px] text-muted"><ClassBadge value={e.classification} /><span>{e.owner_name}</span><span className="text-line">|</span><span>{e.full_address}</span></div>
          <p className="mb-4 rounded-md border border-line bg-bg px-4 py-3 text-[14px]">Scheduled. It is waiting for the inspector to submit it from the mobile app.</p>
          <dl>
            <Row label="Inspection no.">{i.inspection_no}</Row>
            <Row label="Scheduled for">{fmtDate(i.scheduled_for || i.inspected_on)}</Row>
            <Row label="Inspector">{i.inspector?.full_name}</Row>
            <Row label="No. of personnel">{String(i.personnel_count)}</Row>
            <Row label="No. of certificates">{String(i.certificate_count)}</Row>
            <Row label="No. of sanitary permits">{String(i.permit_count ?? 0)}</Row>
          </dl>
        </Modal>
        {sub === 'reschedule' && <ScheduleModal inspection={i} onClose={() => setSub(null)} onSaved={() => { setSub(null); onChanged?.(); onClose(); }} />}
        {sub === 'cancel' && <Confirm title="Cancel scheduled inspection" confirmLabel="Cancel schedule" message="Take this inspection off the inspector's list?" onClose={() => setSub(null)}
          onConfirm={async () => { await api.delete(`/inspections/${i.id}/schedule`); setSub(null); onChanged?.(); onClose(); }} />}
      </>
    );
  }

  return (
    <Modal wide title={e.business_name || 'Inspection'} onClose={onClose}
      footer={<>
        <Button variant="secondary" onClick={onClose}>Close</Button>
        {food && <Button variant="secondary" icon={Printer} onClick={() => printInspectionForm(toast, meta, i)}>Print form</Button>}
        <Button variant="secondary" icon={FileWarning} onClick={() => navigate(`/orders/new?inspection=${i.id}`)}>Create sanitary order</Button>
        <Button icon={Pencil} onClick={() => navigate(`/inspections/${i.id}/edit`)}>Edit inspection</Button>
      </>}>
      <div className="mb-4 flex flex-wrap items-center gap-2 text-[14px] text-muted">
        <ClassBadge value={e.classification} />
        <span>{e.owner_name}</span>
        <span className="text-line">|</span>
        <span>{e.full_address}</span>
      </div>

      {food && i.rating != null && (
        <div className="mb-5 rounded-md border border-line p-4">
          <div className="mb-3 flex flex-wrap items-baseline gap-x-5 gap-y-1">
            <span className="font-display text-[40px] font-semibold leading-none">{i.rating}%</span>
            <span className="text-[14.5px] text-muted">{i.standard}, {i.demerit_total} demerits</span>
          </div>
          <StandardScale rating={i.rating} />
        </div>
      )}

      <dl className="mb-5">
        <Row label="Inspection no.">{i.inspection_no}</Row>
        <Row label="Date of inspection">{fmtDate(i.inspected_on)}</Row>
        <Row label="Date exp.">{i.expires_on ? fmtDate(i.expires_on) : ''}</Row>
        <Row label="Sanitation inspector">{i.inspector?.full_name}</Row>
        <Row label="Sanitary aides">{(i.aides || []).map((a) => a.full_name).join(', ')}</Row>
        <Row label="No. of personnel">{String(i.personnel_count)}</Row>
        <Row label="No. of certificates">{String(i.certificate_count)}</Row>
            <Row label="No. of sanitary permits">{String(i.permit_count ?? 0)}</Row>
        <Row label="Sanitary permit no.">{e.latest_permit?.permit_no}</Row>
        <Row label="Violation/s">{i.violations}</Row>
        {i.submitted_via === 'mobile' && <Row label="Received by">{i.received_by}</Row>}
        {i.submitted_via === 'mobile' && <Row label="Source">Submitted from the mobile app{i.submitted_at ? `, ${fmtDate(i.submitted_at)}` : ''}</Row>}
        {i.latitude != null && i.longitude != null && (
          <Row label="Location"><a className="inline-flex items-center gap-1 text-brand underline" target="_blank" rel="noreferrer" href={`https://www.openstreetmap.org/?mlat=${i.latitude}&mlon=${i.longitude}#map=18/${i.latitude}/${i.longitude}`}><MapPin size={14} />{Number(i.latitude).toFixed(5)}, {Number(i.longitude).toFixed(5)}</a></Row>
        )}
      </dl>

      {(i.photos?.length > 0 || i.owner_signature_url) && (
        <section className="mb-5">
          {i.photos?.length > 0 && (
            <>
              <h3 className="mb-2 text-[16px]">Photos ({i.photos.length})</h3>
              <div className="mb-4 grid grid-cols-3 gap-2 sm:grid-cols-4">
                {i.photos.map((ph) => <a key={ph.id} href={ph.url} target="_blank" rel="noreferrer"><img src={ph.url} alt="Inspection photo" className="aspect-square w-full rounded-md border border-line object-cover" /></a>)}
              </div>
            </>
          )}
          {i.owner_signature_url && (
            <>
              <h3 className="mb-2 text-[16px]">Owner / manager signature</h3>
              <img src={i.owner_signature_url} alt="Owner signature" className="h-24 rounded-md border border-line bg-white p-1" />
            </>
          )}
        </section>
      )}

      {food && (
        <section>
          <h3 className="mb-2 text-[16px]">Checklist: items not complied ({i.items?.length || 0})</h3>
          {i.items?.length ? (
            <ul className="divide-y divide-line rounded-md border border-line">
              {i.items.map((it) => (
                <li key={it.item_no} className="px-3.5 py-2.5 text-[14px]">
                  <p className="font-semibold">{it.item_no}. {it.item_label}</p>
                  {it.assessment && <p className="text-muted">{it.assessment}</p>}
                  {it.corrective_measure && <p><span className="text-muted">To do: </span>{it.corrective_measure}</p>}
                </li>
              ))}
            </ul>
          ) : <p className="text-[14px] text-muted">Every item was complied with.</p>}
        </section>
      )}
    </Modal>
  );
}
