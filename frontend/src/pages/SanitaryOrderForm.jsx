import { useEffect, useState } from 'react';
import { useNavigate, useParams, useSearchParams } from 'react-router-dom';
import { Printer } from 'lucide-react';
import api, { errorMessage, fieldErrors } from '../lib/api';
import { useAuth } from '../context/AuthContext';
import { useMeta } from '../context/MetaContext';
import { Button, Card, ClassBadge, Confirm, Field, Input, PageHeader, Select, Textarea, useToast } from '../components/ui';
import { ORDER_TEMPLATES, ORDER_TYPES, guessOrderType } from '../lib/orderTemplates';
import SearchSelect, { personOption, personValue } from '../components/SearchSelect';
import { today } from '../lib/format';
import { printOrder } from '../lib/printActions';
import { FormSkeleton } from '../components/Skeletons';

export default function SanitaryOrderForm() {
  const { id } = useParams();
  const editing = !!id;
  const [sp] = useSearchParams();
  const { meta } = useMeta();
  const { isAdmin } = useAuth();
  const toast = useToast();
  const navigate = useNavigate();

  const [est, setEst] = useState(null);
  const [inspectionId, setInspectionId] = useState(null);
  const [people, setPeople] = useState([]);
  const [f, setF] = useState({ inspected_on: today(), reinspected_on: '', processed_on: today(), violations_noted: '', order_text: '' });
  const [head, setHead] = useState(null);
  const [physician, setPhysician] = useState(null);
  const [team, setTeam] = useState([]);
  const [orderType, setOrderType] = useState('general');
  const [order, setOrder] = useState(null);
  const [loading, setLoading] = useState(true);
  const [busy, setBusy] = useState(false);
  const [errors, setErrors] = useState({});
  const [confirmDelete, setConfirmDelete] = useState(false);

  useEffect(() => {
    (async () => {
      const ppl = (await api.get('/personnel')).data.data;
      setPeople(ppl);
      const headDefault = ppl.find((p) => p.role === 'inspector' && p.is_head) || null;
      const physDefault = ppl.find((p) => p.role === 'physician' && p.is_head) || null;
      try {
        if (editing) {
          const { data: o } = await api.get(`/sanitary-orders/${id}`);
          setOrder(o); setEst(o.establishment); setInspectionId(o.inspection_id); setOrderType(o.order_type || 'general');
          setF({ inspected_on: o.inspected_on, reinspected_on: o.reinspected_on || '', processed_on: o.processed_on, violations_noted: o.violations_noted, order_text: o.order_text });
          setHead(o.head_inspector); setPhysician(o.physician); setTeam(o.personnel);
        } else {
          setHead(headDefault); setPhysician(physDefault);
          if (sp.get('inspection')) {
            // Fill the order from the inspection it follows.
            const { data: i } = await api.get(`/inspections/${sp.get('inspection')}`);
            setEst(i.establishment); setInspectionId(i.id);
            const lines = i.items.map((x) => `${x.item_no}. ${x.item_label}${x.assessment ? ` – ${x.assessment}` : ''}`);
            const fixes = i.items.filter((x) => x.corrective_measure).map((x, n) => `${n + 1}. ${x.corrective_measure}`);
            setF((x) => ({ ...x, inspected_on: i.inspected_on, violations_noted: [...lines, i.violations].filter(Boolean).join('\n'), order_text: fixes.join('\n') }));
            setTeam([i.inspector, ...i.aides].filter(Boolean).slice(0, 5));
          } else if (sp.get('establishment')) {
            const { data: e } = await api.get(`/establishments/${sp.get('establishment')}`);
            setEst(e); pickEstablishment(e);
          }
        }
      } catch (x) { toast(errorMessage(x), 'error'); }
      setLoading(false);
    })();
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [id]);

  // Choosing the form puts that form's standard wording in the two boxes (asking first if they were already filled in).
  const applyType = (value) => {
    setOrderType(value);
    const t = ORDER_TEMPLATES[value];
    if (!t) return;
    const empty = !f.violations_noted.trim() && !f.order_text.trim();
    const standard = Object.values(ORDER_TEMPLATES).some((x) => x.violations === f.violations_noted && x.order === f.order_text);
    if (empty || standard || window.confirm('Replace the violations and the order with the standard wording of this form?')) {
      setF((x) => ({ ...x, violations_noted: t.violations, order_text: t.order }));
    }
  };

  // A newly chosen establishment preselects its form (a sari-sari store gets the sari-sari order, and so on).
  const pickEstablishment = (e) => {
    setEst(e);
    if (e && !editing && !inspectionId && orderType === 'general') applyType(guessOrderType(e));
  };

  const fetchEst = async (q) => (await api.get('/establishments', { params: { q, per_page: 10 } })).data.data;
  const set = (k) => (e) => setF((x) => ({ ...x, [k]: e.target.value }));
  const err = (k) => errors[k];

  const save = async (e) => {
    e.preventDefault();
    setBusy(true); setErrors({});
    const payload = { establishment_id: est?.id, inspection_id: inspectionId, order_type: orderType, ...f, reinspected_on: f.reinspected_on || null, head_inspector_id: head?.id || null, physician_id: physician?.id || null, personnel_ids: team.map((p) => p.id) };
    try {
      const { data } = editing ? await api.put(`/sanitary-orders/${id}`, payload) : await api.post('/sanitary-orders', payload);
      toast('Sanitary order saved.');
      if (!editing) navigate(`/orders/${data.id}/edit`); else setOrder(data);
    } catch (x) { setErrors(fieldErrors(x)); toast(errorMessage(x), 'error'); } finally { setBusy(false); }
  };

  if (loading || !meta) return <FormSkeleton fields={6} />;

  return (
    <form onSubmit={save}>
      <PageHeader title={editing ? 'Sanitary Order' : 'New sanitary order'} actions={<>
        {editing && <Button variant="secondary" icon={Printer} onClick={() => printOrder(toast, meta, { ...order, order_type: orderType, personnel: team, head_inspector: head, physician, establishment: est, ...f })}>Print</Button>}
        {editing && isAdmin && <Button variant="danger" onClick={() => setConfirmDelete(true)}>Delete</Button>}
        <Button variant="secondary" onClick={() => navigate('/orders')}>Cancel</Button>
        <Button type="submit" loading={busy} disabled={!est}>Save order</Button></>} />
      <Card title="Establishment">
        <div className="rows">
          <Field label="Establishment" required className="md:col-span-2" error={err('establishment_id')}>
            {editing || inspectionId ? <div className="flex items-center gap-2 rounded-md border border-line bg-bg px-3 py-2 text-[14px]"><b>{est?.business_name}</b>{est && <ClassBadge value={est.classification} />}</div> : (
              <SearchSelect value={est} onChange={pickEstablishment} fetcher={fetchEst} minChars={2}
                renderOption={(e) => ({ title: e.business_name, subtitle: [e.entity_no, e.nature_of_business].filter(Boolean).join(' | ') })} renderValue={(e) => ({ chip: e.entity_no, text: e.business_name })} placeholder="Search the establishment" />)}
          </Field>
          {est && <>
            <Field label="Name of owner"><Input disabled value={est.owner_name || ''} /></Field>
            <Field label="Nature of business"><Input disabled value={est.nature_of_business || ''} /></Field>
            <Field label="Address" className="md:col-span-2"><Input disabled value={est.full_address || ''} /></Field></>}
        </div>
      </Card>

      <Card className="mt-8" title="Order">
        <div className="rows">
          <Field label="Form" className="md:col-span-3" hint="Each form prints in the layout of the City Health Office's signed order">
            <Select value={orderType} onChange={(e) => applyType(e.target.value)}>
              {ORDER_TYPES.map((t) => <option key={t.value} value={t.value}>{t.label}</option>)}
            </Select>
          </Field>
          <Field label="Date of inspection" required error={err('inspected_on')}><Input type="date" value={f.inspected_on} onChange={set('inspected_on')} /></Field>
          <Field label="2nd inspection date" hint="Only if the order cites two dates" error={err('reinspected_on')}><Input type="date" value={f.reinspected_on} onChange={set('reinspected_on')} /></Field>
          <Field label="Date of process" required error={err('processed_on')}><Input type="date" value={f.processed_on} onChange={set('processed_on')} /></Field>
          <Field label="Sanitary violations noted" required className="md:col-span-3" error={err('violations_noted')}><Textarea rows={6} value={f.violations_noted} onChange={set('violations_noted')} /></Field>
          <Field label="Sanitary order for implementation" required className="md:col-span-3" error={err('order_text')}><Textarea rows={6} value={f.order_text} onChange={set('order_text')} /></Field>
          <Field label="Head inspector" error={err('head_inspector_id')}><SearchSelect value={head} onChange={setHead} options={people.filter((p) => p.role === 'inspector')} renderOption={personOption} renderValue={personValue} placeholder="Head inspector" /></Field>
          <Field label="Physician" error={err('physician_id')}><SearchSelect value={physician} onChange={setPhysician} options={people.filter((p) => p.role === 'physician')} renderOption={personOption} renderValue={personValue} placeholder="City health officer" /></Field>
          <Field label="Inspected by (up to 5)" error={err('personnel_ids')}><SearchSelect multiple max={5} value={team} onChange={setTeam} options={people.filter((p) => p.role !== 'physician')} renderOption={personOption} renderValue={personValue} placeholder="Inspectors and aides" /></Field>
        </div>
      </Card>
      {confirmDelete && <Confirm title="Delete sanitary order" message="Delete this sanitary order? This cannot be undone." onClose={() => setConfirmDelete(false)}
        onConfirm={async () => { await api.delete(`/sanitary-orders/${id}`); toast('Sanitary order deleted.'); navigate('/orders'); }} />}
    </form>
  );
}
