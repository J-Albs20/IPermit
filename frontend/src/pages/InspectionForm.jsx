import { useEffect, useMemo, useState } from 'react';
import { useNavigate, useParams, useSearchParams } from 'react-router-dom';
import { Minus, Plus } from 'lucide-react';
import api, { errorMessage, fieldErrors } from '../lib/api';
import { useAuth } from '../context/AuthContext';
import { useMeta } from '../context/MetaContext';
import { Button, Card, ClassBadge, Confirm, Field, Input, PageHeader, Select, StandardBadge, Textarea, useToast } from '../components/ui';
import SearchSelect, { personOption, personValue } from '../components/SearchSelect';
import StandardScale from '../components/StandardScale';
import { today } from '../lib/format';
import { FormSkeleton } from '../components/Skeletons';

const standardFor = (rating, meta) => (meta.standards.find((s) => rating >= s.min) || { label: meta.below_standard }).label;

export default function InspectionForm() {
  const { id } = useParams();
  const editing = !!id;
  const [sp] = useSearchParams();
  const { meta } = useMeta();
  const { isAdmin } = useAuth();
  const toast = useToast();
  const navigate = useNavigate();

  const [est, setEst] = useState(null);
  const [people, setPeople] = useState([]);
  const [f, setF] = useState({ inspected_on: today(), personnel_count: 0, certificate_count: 0, violations: '', assessment: '', measurement: '' });
  const [inspector, setInspector] = useState(null);
  const [aides, setAides] = useState([]);
  const [rows, setRows] = useState([]); // { item_no, assessment, corrective_measure }
  const [loading, setLoading] = useState(editing);
  const [busy, setBusy] = useState(false);
  const [errors, setErrors] = useState({});
  const [confirmDelete, setConfirmDelete] = useState(false);

  const food = est?.classification === 'food';

  const adopt = (e) => {
    setEst(e);
    if (e && !editing) setF((x) => ({ ...x, personnel_count: e.employees_count ?? 0, certificate_count: e.health_cards_count ?? 0 }));
  };

  useEffect(() => {
    api.get('/personnel').then((r) => setPeople(r.data.data));
  }, []);

  useEffect(() => {
    if (editing) {
      api.get(`/inspections/${id}`).then(({ data: i }) => {
        setEst({ ...i.establishment, id: i.establishment_id });
        setF({ inspected_on: i.inspected_on, personnel_count: i.personnel_count, certificate_count: i.certificate_count, violations: i.violations || '', assessment: i.assessment || '', measurement: i.measurement || '' });
        setInspector(i.inspector); setAides(i.aides);
        setRows(i.items.map((x) => ({ item_no: x.item_no, assessment: x.assessment || '', corrective_measure: x.corrective_measure || '' })));
      }).catch((x) => toast(errorMessage(x), 'error')).finally(() => setLoading(false));
    } else if (sp.get('establishment') && meta) {
      api.get('/establishments', { params: { per_page: 'all' } }).then((r) => adopt(r.data.data.find((e) => String(e.id) === sp.get('establishment')) || null));
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [id, !!meta]);

  useEffect(() => { if (!inspector && !editing) setInspector(people.find((p) => p.role === 'inspector' && p.is_head) || null); }, [people, editing, inspector]);

  const fetchEst = async (q) => (await api.get('/establishments', { params: { q, per_page: 10 } })).data.data;

  const demerits = rows.filter((r) => r.item_no).length * (meta?.demerit_points || 5);
  const rating = Math.max(0, 100 - demerits);
  const used = new Set(rows.map((r) => Number(r.item_no)).filter(Boolean));
  const setRow = (i, k, v) => setRows((rs) => rs.map((r, n) => (n === i ? { ...r, [k]: v } : r)));
  const set = (k) => (e) => setF((x) => ({ ...x, [k]: e.target.value }));

  const save = async (e) => {
    e.preventDefault();
    setBusy(true); setErrors({});
    const payload = {
      establishment_id: est?.id, ...f, inspector_id: inspector?.id, aide_ids: aides.map((a) => a.id),
      items: food ? rows.filter((r) => r.item_no).map((r) => ({ ...r, item_no: Number(r.item_no) })) : [],
    };
    try {
      if (editing) await api.put(`/inspections/${id}`, payload); else await api.post('/inspections', payload);
      toast('Inspection saved.'); navigate('/inspections');
    } catch (x) { setErrors(fieldErrors(x)); toast(errorMessage(x), 'error'); } finally { setBusy(false); }
  };

  if (loading || !meta) return <FormSkeleton fields={8} />;
  const err = (k) => errors[k];

  return (
    <form onSubmit={save}>
      <PageHeader title={editing ? 'Inspection' : 'New inspection'} actions={<>
        {editing && isAdmin && <Button variant="danger" onClick={() => setConfirmDelete(true)}>Delete</Button>}
        <Button variant="secondary" onClick={() => navigate('/inspections')}>Cancel</Button>
        <Button type="submit" loading={busy} disabled={!est}>Save inspection</Button></>} />

      <Card title="Inspection details">
        <div className="rows">
          <Field label="Establishment" required className="md:col-span-2" error={err('establishment_id')}>
            {editing ? <div className="flex items-center gap-2 rounded-md border border-line bg-bg px-3 py-2 text-[14px]"><b>{est?.business_name}</b> <ClassBadge value={est?.classification} /></div> : (
              <SearchSelect value={est} onChange={adopt} fetcher={fetchEst} minChars={2}
                renderOption={(e) => ({ title: e.business_name, subtitle: [e.entity_no, e.nature_of_business, e.classification === 'food' ? 'Food' : 'Non-food'].filter(Boolean).join(' | ') })}
                renderValue={(e) => ({ chip: e.entity_no, text: e.business_name })} placeholder="Search the establishment" searchPlaceholder="Name of establishment" />)}
          </Field>
          <Field label="No. of personnel" required error={err('personnel_count')} hint="Defaults to the employees listed"><Input type="number" min="0" value={f.personnel_count} onChange={set('personnel_count')} /></Field>
          <Field label="No. of certificates (health cards)" required error={err('certificate_count')} hint="Defaults to this year's health cards; editable"><Input type="number" min="0" value={f.certificate_count} onChange={set('certificate_count')} /></Field>
          <Field label="Sanitation inspector" required error={err('inspector_id')}>
            <SearchSelect value={inspector} onChange={setInspector} options={people.filter((p) => p.role === 'inspector')} renderOption={personOption} renderValue={personValue} placeholder="Select inspector" /></Field>
          <Field label="Sanitary aides (up to 4)" error={err('aide_ids')}>
            <SearchSelect multiple max={4} value={aides} onChange={setAides} options={people.filter((p) => p.role === 'aide')} renderOption={personOption} renderValue={personValue} placeholder="Select aides" /></Field>
          <Field label="Date of inspection" required error={err('inspected_on')}><Input type="date" value={f.inspected_on} onChange={set('inspected_on')} /></Field>
          <Field label="Violation/s" className="md:col-span-2" error={err('violations')}><Textarea value={f.violations} onChange={set('violations')} /></Field>
          <Field label="Assessment" className="md:col-span-2" error={err('assessment')}><Textarea value={f.assessment} onChange={set('assessment')} /></Field>
          <Field label="Measurement" className="md:col-span-2" error={err('measurement')}><Textarea value={f.measurement} onChange={set('measurement')} /></Field>
        </div>
      </Card>

      {est && !food && <p className="mt-6 max-w-[62ch] border-l-2 border-line pl-3 text-[14px] text-muted">The 20-item checklist and rating apply to <b>food</b> establishments only. This inspection records the counts and the violations.</p>}

      {food && (
        <Card className="mt-8" title="Sanitary checklist (food)">
          <div className="sticky -top-7 z-10 -mx-5 mb-5 border-b border-line bg-card/95 px-5 pb-4 pt-1 backdrop-blur">
            <div className="mb-3 flex flex-wrap items-baseline gap-x-6 gap-y-1">
              <p className="font-display text-[44px] font-semibold leading-none">{rating}%</p>
              <p className="text-[14.5px] text-muted">{rows.filter((r) => r.item_no).length} items not complied × {meta.demerit_points} = <b className="text-ink">{demerits} demerits</b>, rated <b className="text-ink">{standardFor(rating, meta)}</b></p>
            </div>
            <div className="max-w-[640px]"><StandardScale rating={rating} /></div>
          </div>
          <div className="border-t-2 border-ink">
            <div className="hidden grid-cols-[40px_minmax(0,1.1fr)_minmax(0,1fr)_minmax(0,1fr)] gap-3 border-b border-line px-1 py-2 text-[12.5px] font-semibold text-muted md:grid">
              <span /><span>Item not complied (demerit)</span><span>Assessment</span><span>Recommended corrective measures</span>
            </div>
            {rows.map((r, i) => (
              <div key={i} className="grid items-start gap-2 border-b border-line px-1 py-2.5 md:grid-cols-[40px_minmax(0,1.1fr)_minmax(0,1fr)_minmax(0,1fr)] md:gap-3">
                <div><Button variant="danger" size="sm" icon={Minus} aria-label="Delete row" onClick={() => setRows((rs) => rs.filter((_, n) => n !== i))} /></div>
                <div><Select value={r.item_no} onChange={(e) => setRow(i, 'item_no', e.target.value)} aria-label="Demerit item">
                  <option value="">Select item…</option>
                  {Object.entries(meta.items).filter(([no]) => !used.has(Number(no)) || Number(no) === Number(r.item_no)).map(([no, label]) => <option key={no} value={no}>{no}. {label}</option>)}</Select>
                  {errors[`items.${i}.item_no`] && <p className="text-[12.5px] text-red">{errors[`items.${i}.item_no`]}</p>}</div>
                <Input value={r.assessment} onChange={(e) => setRow(i, 'assessment', e.target.value)} placeholder="Assessment" aria-label="Assessment" />
                <Input value={r.corrective_measure} onChange={(e) => setRow(i, 'corrective_measure', e.target.value)} placeholder="Corrective measure" aria-label="Corrective measure" />
              </div>))}
            {rows.length === 0 && <p className="py-6 text-center text-[14px] text-muted">No demerits. Add a row for each item that was not complied with (each is 5 demerits).</p>}
          </div>
          <Button className="mt-3" variant="secondary" size="sm" icon={Plus} disabled={rows.length >= 20} onClick={() => setRows((rs) => [...rs, { item_no: '', assessment: '', corrective_measure: '' }])}>Add demerit</Button>
        </Card>
      )}

      {confirmDelete && <Confirm title="Delete inspection" message="Delete this inspection? This cannot be undone." onClose={() => setConfirmDelete(false)}
        onConfirm={async () => { await api.delete(`/inspections/${id}`); toast('Inspection deleted.'); navigate('/inspections'); }} />}
    </form>
  );
}
