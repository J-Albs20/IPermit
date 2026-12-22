import { useEffect, useState } from 'react';
import { useLocation, useNavigate, useParams, useSearchParams } from 'react-router-dom';
import api, { errorMessage, fieldErrors } from '../lib/api';
import { useMeta } from '../context/MetaContext';
import { Button, Card, Field, Input, PageHeader, Select, useToast } from '../components/ui';
import AddressInput, { ADDRESS_OPTION_KEY } from '../components/AddressInput';
import PhotoCapture from '../components/PhotoCapture';
import SearchSelect, { personOption, personValue } from '../components/SearchSelect';
import { fmtDate, today } from '../lib/format';
import { isBlank, scrollToFirstError } from '../lib/validation';
import { FormSkeleton } from '../components/Skeletons';

const NO_ADDR = { street: '', barangay: '', city: '', province: '' };
const addrOf = (e) => ({ street: e?.street || '', barangay: e?.barangay || '', city: e?.city || '', province: e?.province || '' });
const BLANK = { entity_no: '', full_name: '', occupation: '', age: '', sex: '', nationality: 'Filipino' };

export default function HealthCardForm() {
  const { id } = useParams();
  const editing = !!id;
  const { meta, reload } = useMeta();
  const toast = useToast();
  const navigate = useNavigate();
  const location = useLocation();
  const [sp] = useSearchParams();
  const estParam = sp.get('establishment'); // set when opened from an establishment's "Add employee"
  const fromEst = !editing && !!estParam;

  const [picked, setPicked] = useState(null); // person chosen from SCIMS
  const [manual, setManual] = useState(false);
  const [scimsOff, setScimsOff] = useState(false);
  const [f, setF] = useState(BLANK);
  const [rc, setRc] = useState({ or_no: '', or_date: '', or_amount: '' }); // optional official receipt
  const setR = (k) => (ev) => { setRc((r) => ({ ...r, [k]: ev.target.value })); setErrors((e) => { const n = { ...e }; delete n[k]; return n; }); };
  const [est, setEst] = useState(null); // optional registered establishment
  const [estLocked, setEstLocked] = useState(null);
  const [addr, setAddr] = useState(NO_ADDR); // street, barangay, city, province of the place of work
  const [people, setPeople] = useState([]);
  const [inspector, setInspector] = useState(null);
  const [physician, setPhysician] = useState(null);
  const [hcNo, setHcNo] = useState('');
  const [photo, setPhoto] = useState(null); // 1x1 ID photo as a data URL
  const [photoChanged, setPhotoChanged] = useState(false); // an edit only sends the photo when it was changed
  const changePhoto = (v) => { setPhoto(v); setPhotoChanged(true); };
  const [loading, setLoading] = useState(editing);
  const [busy, setBusy] = useState(false);
  const [errors, setErrors] = useState({});

  useEffect(() => {
    api.get('/personnel').then((r) => {
      setPeople(r.data.data);
      if (!editing) {
        setInspector(r.data.data.find((p) => p.role === 'inspector' && p.is_head) || null);
        setPhysician(r.data.data.find((p) => p.role === 'physician' && p.is_head) || null);
      }
    });
  }, [editing]);

  useEffect(() => {
    if (!fromEst) return;
    api.get(`/establishments/${estParam}`).then(({ data: e }) => {
      setEst(e); setAddr(addrOf(e));
      setManual(false);
    }).catch((x) => toast(errorMessage(x), 'error'));
  }, [fromEst, estParam, toast]);

  useEffect(() => {
    if (!editing) return;
    api.get(`/health-cards/${id}`).then(({ data: d }) => {
      setF({ entity_no: d.person.entity_no || '', full_name: d.person.full_name, occupation: d.person.occupation || '', age: d.person.age ?? '', sex: d.person.sex || '', nationality: d.person.nationality || '' });
      setPhoto(d.person.photo || null);
      const official = (d.receipts || []).find((r) => r.or_type === 'Official Receipt');
      if (official) setRc({ or_no: official.or_number || '', or_date: official.or_date || '', or_amount: official.or_amount ?? '' });
      setInspector(d.inspector); setPhysician(d.physician); setHcNo(d.card.hc_no); setEstLocked(d.establishment); setAddr({ ...NO_ADDR, ...Object.fromEntries(Object.entries(d.work_address || {}).map(([k, v]) => [k, v || ''])) });
    }).catch((x) => toast(errorMessage(x), 'error')).finally(() => setLoading(false));
  }, [id, editing, toast]);

  const clear = (...keys) => setErrors((e) => { const n = { ...e }; keys.forEach((k) => delete n[k]); return n; });
  const set = (k) => (e) => { setF((x) => ({ ...x, [k]: e.target.value })); clear(k); };
  const err = (k) => errors[k];
  const showDetails = editing || manual || !!picked;
  const fromScims = !editing && !!picked && !manual;

  const pick = (p) => {
    setPicked(p); setErrors({});
    setF(p ? { entity_no: p.entity_no || '', full_name: p.full_name || '', occupation: p.occupation || '', age: p.age ?? '', sex: p.sex || '', nationality: p.nationality || 'Filipino' } : BLANK);
  };
  const startManual = () => { setManual(true); setPicked(null); setF(BLANK); };

  const personFetcher = async (q) => {
    const { data } = await api.get('/scims/individuals', { params: { q } });
    setScimsOff(data.enabled === false);
    return data.results.map((r) => ({ ...r, id: r.entity_no || r.full_name }));
  };
  const estFetcher = async (q) => (await api.get('/establishments', { params: { q, per_page: 10 } })).data.data;

  const chooseEst = (e) => {
    setEst(e);
    if (e) setAddr(addrOf(e));
  };

  // Error trap: only the important parts. Nothing is sent while one of these is wrong.
  const validate = () => {
    const v = {};
    if (isBlank(f.full_name)) v.full_name = 'Enter the name of the person.';
    if (est && isBlank(f.entity_no)) v.entity_no = 'Entity no. is required to add the person to the establishment\'s employee list.';
    if (f.age !== '' && !(Number.isInteger(Number(f.age)) && Number(f.age) >= 0 && Number(f.age) <= 120)) v.age = 'Age must be a whole number from 0 to 120.';
    if (!inspector) v.inspector_id = 'Select the sanitary inspector.';
    if (!physician) v.physician_id = 'Select the city health officer.';
    // the official receipt is optional, but if it is started it must be complete and sensible
    const hasOr = !isBlank(rc.or_no) || !isBlank(rc.or_date) || rc.or_amount !== '';
    if (hasOr) {
      if (isBlank(rc.or_no)) v.or_no = 'Enter the official receipt no.';
      if (isBlank(rc.or_date)) v.or_date = 'Enter the receipt date.';
      else if (rc.or_date > today()) v.or_date = 'The receipt date cannot be in the future.';
      if (rc.or_amount !== '' && !(Number(rc.or_amount) >= 0)) v.or_amount = 'The amount cannot be negative.';
    }
    return v;
  };

  const submit = async (ev) => {
    ev.preventDefault();
    const problems = validate();
    if (Object.keys(problems).length) { setErrors(problems); toast('Please fix the highlighted fields.', 'error'); scrollToFirstError(); return; }
    setBusy(true); setErrors({});
    const payload = { ...f, ...addr, or_no: rc.or_no.trim() || null, or_date: rc.or_date || null, or_amount: rc.or_amount === '' ? null : Number(rc.or_amount), age: f.age === '' ? null : Number(f.age), sex: f.sex || null, inspector_id: inspector?.id, physician_id: physician?.id, establishment_id: est?.id || null };
    if (!editing || photoChanged) payload.photo = photo || null;
    try {
      const { data } = editing ? await api.put(`/health-cards/${id}`, payload) : await api.post('/health-cards', payload);
      reload(); // new streets / barangays show up in the dropdowns
      toast(editing ? 'Health certificate saved.' : `Health certificate ${data.card.hc_no} issued.`);
      navigate(`/health-cards/${data.card.id}`, fromEst ? { state: { back: location.state?.back || { to: `/permits/${est.id}`, label: est.business_name } } } : undefined);
    } catch (x) { setErrors(fieldErrors(x)); toast(errorMessage(x), 'error'); } finally { setBusy(false); }
  };

  if (loading || !meta) return <FormSkeleton fields={8} />;

  return (
    <form onSubmit={submit}>
      <PageHeader title={editing ? 'Edit health certificate' : 'New health certificate'} subtitle={editing ? `Registration no. ${hcNo}. The number and dates stay as issued.` : fromEst && est ? `Adding an employee of ${est.business_name}. The certificate is issued today and the person joins its employee list.` : 'Issued today and valid until the end of the year. No establishment is needed.'}
        actions={<><Button variant="secondary" onClick={() => navigate(editing ? `/health-cards/${id}` : fromEst ? `/permits/${estParam}` : '/health-cards')}>Cancel</Button><Button type="submit" loading={busy} disabled={!showDetails}>{editing ? 'Save changes' : 'Issue certificate'}</Button></>} />

      <Card title="Person">
        <div className="rows">
          {!editing && (
            <>
              <Field label="Registration no." hint="Generated automatically"><Input disabled value={meta.next_hc_no || ''} /></Field>
              <Field label="Date of issuance"><Input disabled value={fmtDate(meta.today)} /></Field>
              <Field label="Date of expiration" hint="End of the year"><Input disabled value={fmtDate(meta.year_end)} /></Field>
              <Field label="Select individual" required error={err('full_name')}>
                {manual ? (
                  <p className="rounded-md border border-line bg-bg px-3 py-2 text-[13.5px] text-muted">Typing the details by hand. <button type="button" className="font-semibold text-brand underline" onClick={() => { setManual(false); pick(null); }}>Search SCIMS instead</button></p>
                ) : (
                  <>
                    <SearchSelect value={picked} onChange={pick} fetcher={personFetcher} minChars={2} getKey={(i) => i.id}
                      renderOption={(p) => ({ title: p.full_name, subtitle: [p.entity_no, p.occupation].filter(Boolean).join(' | ') })}
                      renderValue={(p) => ({ chip: p.entity_no, text: p.full_name })}
                      placeholder="Search the individual in SCIMS" searchPlaceholder="Name of the person"
                      emptyText={scimsOff ? 'SCIMS is not switched on. Enter the details manually.' : 'No matches.'} />
                    <button type="button" className="mt-1 text-[13px] font-semibold text-brand underline" onClick={startManual}>Not in SCIMS? Enter details manually</button>
                  </>
                )}
              </Field>
            </>
          )}
          {showDetails && (
            <>
              <Field label="Name" required error={err('full_name')}><Input disabled={fromScims} value={f.full_name} onChange={set('full_name')} /></Field>
              <Field label="Entity no." required={!!est} error={err('entity_no')}><Input disabled={fromScims} value={f.entity_no} onChange={set('entity_no')} /></Field>
              <Field label="Occupation" error={err('occupation')}><Input value={f.occupation} onChange={set('occupation')} /></Field>
              <Field label="Age" error={err('age')}><Input type="number" min="0" max="120" className="max-w-[120px]" value={f.age} onChange={set('age')} /></Field>
              <Field label="Sex" error={err('sex')}><Select className="max-w-[200px]" value={f.sex} onChange={set('sex')}><option value="">Not stated</option><option>Male</option><option>Female</option></Select></Field>
              <Field label="Nationality" error={err('nationality')}><Input value={f.nationality} onChange={set('nationality')} /></Field>
            </>
          )}
        </div>
      </Card>

      {showDetails && (
        <>
          <Card className="mt-8" title="ID photo">
            <PhotoCapture value={photo} onChange={changePhoto} error={err('photo')} />
          </Card>

          <Card className="mt-8" title="Place of work and receipt (optional)">
            <div className="rows">
              {editing ? (
                <Field label="Registered establishment"><Input disabled value={estLocked?.business_name || 'None'} /></Field>
              ) : (
                <>
                  <Field label="Registered establishment" hint={fromEst ? 'Filled in from the establishment you came from' : 'Leave empty if the person has no sanitary permit establishment. Choosing one also adds the person to its employee list.'}>
                    {fromEst ? <Input disabled value={est?.business_name || 'Loading…'} /> : (
                      <SearchSelect value={est} onChange={chooseEst} fetcher={estFetcher} minChars={2}
                        renderOption={(e) => ({ title: e.business_name, subtitle: [e.entity_no, e.nature_of_business].filter(Boolean).join(' | ') })}
                        renderValue={(e) => ({ chip: e.entity_no, text: e.business_name })} placeholder="Search a registered establishment" />
                    )}
                  </Field>
                </>
              )}
              <div className="field" role="group" aria-labelledby="place-of-work-label">
                <span id="place-of-work-label" className="field-label mb-1 block text-[13.5px] font-medium text-ink">Place of work</span>
                <div className="field-body grid gap-3.5 sm:grid-cols-2">
                  {['street', 'barangay', 'city', 'province'].map((k) => (
                    <AddressInput key={k} label={k[0].toUpperCase() + k.slice(1)} value={addr[k]} error={err(k)}
                      options={meta.address_options?.[ADDRESS_OPTION_KEY[k]] || []}
                      onChange={(v) => setAddr((x) => ({ ...x, [k]: v }))} />
                  ))}
                </div>
              </div>
              <Field label="Official receipt no." error={err('or_no')} hint="Up to 11 characters"><Input maxLength={11} value={rc.or_no} onChange={setR('or_no')} /></Field>
              <Field label="Receipt date" error={err('or_date')}><Input type="date" value={rc.or_date} onChange={setR('or_date')} /></Field>
              <Field label="Receipt amount" error={err('or_amount')}><Input type="number" min="0" step="0.01" className="max-w-[160px]" value={rc.or_amount} onChange={setR('or_amount')} /></Field>
            </div>
          </Card>

          <Card className="mt-8" title="Signatories">
            <div className="rows">
              <Field label="Sanitary inspector" required error={err('inspector_id')}>
                <SearchSelect value={inspector} onChange={(p) => { setInspector(p); clear('inspector_id'); }} options={people.filter((p) => p.role === 'inspector')} renderOption={personOption} renderValue={personValue} placeholder="Select inspector" /></Field>
              <Field label="City health officer" required error={err('physician_id')}>
                <SearchSelect value={physician} onChange={(p) => { setPhysician(p); clear('physician_id'); }} options={people.filter((p) => p.role === 'physician')} renderOption={personOption} renderValue={personValue} placeholder="Select physician" /></Field>
            </div>
          </Card>
        </>
      )}
    </form>
  );
}
