import { useEffect, useState } from 'react';
import api, { errorMessage, fieldErrors } from '../lib/api';
import { Button, ClassBadge, Field, Input, Modal, useToast } from './ui';
import SearchSelect, { personOption, personValue } from './SearchSelect';
import { useMeta } from '../context/MetaContext';

/**
 * Assign an inspection to an inspector for a date. They see it in the mobile app.
 * Pass `inspection` to change the inspector or date of one that is still scheduled.
 */
export default function ScheduleModal({ inspection, establishment: presetEstablishment, onClose, onSaved }) {
  const toast = useToast();
  const { meta } = useMeta();
  const today = meta?.today; // the server's date: the office clock decides what "today" is
  const editing = !!inspection;
  const [est, setEst] = useState(inspection?.establishment || presetEstablishment || null);
  const [people, setPeople] = useState([]);
  const [inspector, setInspector] = useState(inspection?.inspector || null);
  const [date, setDate] = useState(inspection?.scheduled_for || inspection?.inspected_on || today || '');
  const [busy, setBusy] = useState(false);
  const [errors, setErrors] = useState({});

  // Only inspectors who can sign in on the phone can be given work.
  useEffect(() => {
    api.get('/personnel', { params: { role: 'inspector' } }).then((r) => setPeople(r.data.data.filter((p) => p.account)));
  }, []);

  const fetchEst = async (q) => (await api.get('/establishments', { params: { q, per_page: 10 } })).data.data;

  const save = async () => {
    setBusy(true); setErrors({});
    try {
      const body = { inspector_id: inspector?.id, scheduled_for: date };
      if (editing) await api.put(`/inspections/${inspection.id}/schedule`, body);
      else await api.post('/inspections/schedule', { ...body, establishment_id: est?.id });
      toast(editing ? 'Inspection rescheduled.' : 'Inspection scheduled. It is on the inspector’s phone now.');
      onSaved();
    } catch (x) { setErrors(fieldErrors(x)); toast(errorMessage(x), 'error'); } finally { setBusy(false); }
  };

  return (
    <Modal title={editing ? 'Reschedule inspection' : 'Schedule inspection'} onClose={onClose}
      footer={<><Button variant="secondary" onClick={onClose}>Cancel</Button><Button loading={busy} disabled={!est || !inspector} onClick={save}>{editing ? 'Save' : 'Schedule'}</Button></>}>
      <div className="grid gap-4">
        <Field label="Establishment" required error={errors.establishment_id}>
          {editing || presetEstablishment ? (
            <div className="flex items-center gap-2 rounded-md border border-line bg-bg px-3 py-2 text-[14px]"><b>{est?.business_name}</b>{est && <ClassBadge value={est.classification} />}</div>
          ) : (
            <SearchSelect value={est} onChange={setEst} fetcher={fetchEst} minChars={2}
              renderOption={(e) => ({ title: e.business_name, subtitle: [e.entity_no, e.nature_of_business, e.classification === 'food' ? 'Food' : 'Non-food'].filter(Boolean).join(' | ') })}
              renderValue={(e) => ({ chip: e.entity_no, text: e.business_name })} placeholder="Search the establishment" />
          )}
        </Field>
        <Field label="Inspector" required error={errors.inspector_id}
          hint={people.length === 0 ? 'No inspector has a mobile app account yet. Create one with: php artisan inspector:create' : 'Only inspectors with a mobile app account are listed.'}>
          <SearchSelect value={inspector} onChange={setInspector} options={people} renderOption={personOption} renderValue={personValue} placeholder="Select inspector" />
        </Field>
        <Field label="Date" required error={errors.scheduled_for}><Input type="date" min={today} value={date} onChange={(e) => setDate(e.target.value)} /></Field>
      </div>
    </Modal>
  );
}
