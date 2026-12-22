import { useEffect, useMemo, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { ImagePlus, Users } from 'lucide-react';
import api, { errorMessage, fieldErrors } from '../lib/api';
import { useMeta } from '../context/MetaContext';
import { Button, Card, Field, Input, PageHeader, Select, useToast } from '../components/ui';
import AddressInput, { ADDRESS_OPTION_KEY } from '../components/AddressInput';
import SearchSelect, { establishmentOption, establishmentValue, personOption, personValue } from '../components/SearchSelect';
import LocationPicker from '../components/LocationPicker';
import { fetchBarangays } from '../lib/psgc';
import { fmtDate, today } from '../lib/format';
import { isBlank, scrollToFirstError } from '../lib/validation';

const BLANK = { entity_no: '', etracs_id: '', business_name: '', owner_name: '', nature_of_business: '', classification: '', street: '', barangay: '', city: '', province: '', latitude: null, longitude: null, night_shift: false };

export default function PermitForm() {
  const { meta, reload } = useMeta();
  const toast = useToast();
  const navigate = useNavigate();

  const [appType, setAppType] = useState('NEW');
  const [picked, setPicked] = useState(null); // juridical (New) or establishment (Renewal)
  const [manual, setManual] = useState(false);
  const [scimsOff, setScimsOff] = useState(false);
  const [biz, setBiz] = useState(BLANK);
  const [employees, setEmployees] = useState([]);
  const [people, setPeople] = useState([]);
  const [inspector, setInspector] = useState(null);
  const [physician, setPhysician] = useState(null);
  const [receipt, setReceipt] = useState({ or_no: '', or_amount: '', or_date: today(), cedula_no: '', cedula_amount: '', cedula_date: today() });
  const [barangays, setBarangays] = useState([]);
  const [logo, setLogo] = useState(null);
  const [busy, setBusy] = useState(false);
  const [errors, setErrors] = useState({});

  const renewal = appType === 'RENEWAL';
  const fromSource = !!picked && !manual; // details come from the picked record
  const editable = !renewal && (manual || !!picked); // address and pin can always be corrected on a New application

  useEffect(() => {
    api.get('/personnel').then((r) => {
      setPeople(r.data.data);
      setInspector((c) => c || r.data.data.find((p) => p.role === 'inspector' && p.is_head) || null);
      setPhysician((c) => c || r.data.data.find((p) => p.role === 'physician' && p.is_head) || null);
    });
    fetchBarangays().then(setBarangays);
  }, []);

  const logoUrl = useMemo(() => (logo ? URL.createObjectURL(logo) : picked?.logo_url || null), [logo, picked]);

  const changeType = (t) => {
    setAppType(t); setPicked(null); setBiz(BLANK); setEmployees([]); setManual(false); setErrors({});
  };

  const pick = (item) => {
    setPicked(item);
    setErrors({});
    if (!item) { setBiz(BLANK); setEmployees([]); return; }
    setBiz({
      entity_no: item.entity_no || '', etracs_id: item.etracs_id || '', business_name: item.business_name || '', owner_name: item.owner_name || '',
      nature_of_business: item.nature_of_business || '', classification: item.classification || '',
      street: item.street || '', barangay: item.barangay || '', city: item.city || meta?.city || '', province: item.province || meta?.province || '',
      latitude: item.latitude ?? null, longitude: item.longitude ?? null, night_shift: !!item.night_shift,
    });
    setEmployees(renewal ? [] : item.employees || []);
  };

  const startManual = () => {
    setManual(true); setPicked(null);
    setBiz({ ...BLANK, city: meta?.city || '', province: meta?.province || '' });
    setEmployees([]);
  };

  const fetcher = async (q) => {
    if (renewal) {
      const { data } = await api.get('/establishments', { params: { q, per_page: 10 } });
      return data.data.map((e) => ({ ...e, status: e.permit?.status }));
    }
    const { data } = await api.get('/scims/juridicals', { params: { q } });
    setScimsOff(data.enabled === false);
    return data.results.map((r) => ({ ...r, id: r.entity_no || r.vamos_id }));
  };

  const clear = (...keys) => setErrors((x) => { const n = { ...x }; keys.forEach((k) => delete n[k]); return n; });
  const setB = (k) => (e) => { setBiz((b) => ({ ...b, [k]: e.target.value })); clear(k, 'entity_no'); };
  const setR = (k) => (e) => { setReceipt((r) => ({ ...r, [k]: e.target.value })); clear(k); };
  const err = (k) => errors[k];
  // Barangays from PSGC plus any already on file, so typing a new one is still possible.
  const barangayOptions = useMemo(() => [...new Set([...barangays, ...(meta?.address_options?.barangays || [])])].sort((a, b) => a.localeCompare(b, undefined, { numeric: true })), [barangays, meta]);

  // Error trap: only the important parts. Nothing is sent while one of these is wrong.
  const validate = () => {
    const v = {};
    if (renewal) {
      if (!picked) v.establishment_id = 'Select the establishment to renew.';
    } else {
      if (!picked && !manual) v.entity_no = 'Select the juridical from SCIMS, or enter the details manually.';
      else if (manual) {
        if (isBlank(biz.business_name)) v.business_name = 'Enter the name of the establishment.';
        if (isBlank(biz.entity_no)) v.entity_no = 'Enter the entity no.';
      } else if (isBlank(biz.business_name) || isBlank(biz.entity_no)) {
        v.entity_no = 'This record has no business name or entity no. Enter the details manually instead.';
      }
      if (!biz.classification) v.classification = 'Select food or non-food.';
      if (isBlank(biz.barangay)) v.barangay = 'Enter the barangay of the establishment.';
    }
    if (!inspector) v.inspector_id = 'Select the sanitary inspector.';
    if (!physician) v.physician_id = 'Select the city health officer.';
    if (isBlank(receipt.or_no)) v.or_no = 'Enter the official receipt no.';
    if (receipt.or_amount === '' || !(Number(receipt.or_amount) >= 0)) v.or_amount = 'Enter the receipt amount (0 or more).';
    if (isBlank(receipt.or_date)) v.or_date = 'Enter the receipt date.';
    else if (receipt.or_date > today()) v.or_date = 'The receipt date cannot be in the future.';
    return v;
  };

  const submit = async (e) => {
    e.preventDefault();
    const problems = validate();
    if (Object.keys(problems).length) { setErrors(problems); toast('Please fix the highlighted fields.', 'error'); scrollToFirstError(); return; }
    setBusy(true); setErrors({});
    const common = { application_type: appType, inspector_id: inspector?.id, physician_id: physician?.id, ...receipt };
    const payload = renewal
      ? { ...common, establishment_id: picked?.id }
      : { ...common, ...biz, latitude: biz.latitude ?? null, longitude: biz.longitude ?? null, employees };
    try {
      const { data: permit } = await api.post('/permits', payload);
      if (logo) {
        const fd = new FormData(); fd.append('logo', logo);
        await api.post(`/establishments/${permit.establishment_id}/logo`, fd).catch(() => toast('Permit saved, but the logo could not be uploaded.', 'error'));
      }
      reload(); // new streets / barangays show up in the dropdowns
      toast(`Sanitary permit ${permit.permit_no} issued.`);
      navigate(`/permits/${permit.establishment_id}`);
    } catch (ex) {
      setErrors(fieldErrors(ex));
      toast(errorMessage(ex), 'error');
    } finally { setBusy(false); }
  };

  const showDetails = renewal ? !!picked : !!picked || manual;
  const nextNo = meta?.next_permit_no;

  return (
    <form onSubmit={submit}>
      <PageHeader title="New sanitary permit" subtitle="Issued today and valid until the end of the year." actions={<>
        <Button variant="secondary" onClick={() => navigate('/permits')}>Cancel</Button>
        <Button type="submit" loading={busy} disabled={!showDetails}>Issue permit</Button>
      </>} />

      <div className="grid gap-8 lg:grid-cols-[minmax(0,1fr)_190px]">
        <Card title="Business information">
          <div className="rows">
            <Field label="Registration no." hint="Generated automatically"><Input disabled value={nextNo || ''} /></Field>
            <Field label="Date issued"><Input disabled value={fmtDate(meta?.today)} /></Field>
            <Field label="Type of application" required>
              <Select value={appType} onChange={(e) => changeType(e.target.value)}><option value="NEW">New</option><option value="RENEWAL">Renewal</option></Select>
            </Field>
            <Field label="Date expiration" hint="End of the year"><Input disabled value={fmtDate(meta?.year_end)} /></Field>

            <Field label={renewal ? 'Select establishment' : 'Select juridical'} required className="sm:col-span-2" error={err('establishment_id') || err('entity_no')}>
              {manual ? (
                <p className="rounded-md border border-line bg-bg px-3 py-2 text-[13px] text-muted">
                  Typing the details by hand. <button type="button" className="font-semibold text-brand underline" onClick={() => { setManual(false); pick(null); }}>Search SCIMS instead</button>
                </p>
              ) : (
                <>
                  <SearchSelect value={picked} onChange={pick} fetcher={fetcher} minChars={2} getKey={(i) => i.id}
                    renderOption={establishmentOption} renderValue={establishmentValue}
                    placeholder={renewal ? 'Search an establishment with a permit' : 'Search the juridical in SCIMS'}
                    searchPlaceholder="Name of establishment" emptyText={scimsOff && !renewal ? 'SCIMS is not switched on. Enter the details manually.' : 'No matches.'} />
                  {!renewal && <button type="button" className="mt-1 text-[12.5px] font-semibold text-brand underline" onClick={startManual}>Not in SCIMS? Enter details manually</button>}
                </>
              )}
            </Field>

            {showDetails && (
              <>
                {manual && (
                  <>
                    <Field label="Name of establishment" required error={err('business_name')}><Input value={biz.business_name} onChange={setB('business_name')} /></Field>
                    <Field label="Entity no." required error={err('entity_no')}><Input value={biz.entity_no} onChange={setB('entity_no')} /></Field>
                    <Field label="Etracs ID" error={err('etracs_id')}><Input value={biz.etracs_id} onChange={setB('etracs_id')} /></Field>
                    <Field label="Owner / manager" error={err('owner_name')}><Input value={biz.owner_name} onChange={setB('owner_name')} /></Field>
                  </>
                )}
                <Field label="Type of establishment" required error={err('classification')}>
                  <Select disabled={renewal} value={biz.classification} onChange={setB('classification')}>
                    <option value="">Select…</option><option value="food">Food</option><option value="non_food">Non-food</option>
                  </Select>
                </Field>
                <Field label="Nature of business" hint={fromSource && biz.nature_of_business ? 'From the juridical record' : undefined} error={err('nature_of_business')}>
                  <Input disabled={renewal || (fromSource && !!biz.nature_of_business)} value={biz.nature_of_business} onChange={setB('nature_of_business')} />
                </Field>
                <Field label="Night shift" hint={renewal ? 'Change this by editing the establishment' : 'Shown on the map and can be filtered there'}>
                  <span className="flex items-center gap-2 py-1.5 text-[14px]">
                    <input type="checkbox" className="h-4 w-4 accent-brand" disabled={renewal} checked={!!biz.night_shift} onChange={(e) => setBiz((b) => ({ ...b, night_shift: e.target.checked }))} />
                    Operates at night
                  </span>
                </Field>
              </>
            )}

            <Field label="Select inspector" required error={err('inspector_id')}>
              <SearchSelect value={inspector} onChange={(p) => { setInspector(p); clear('inspector_id'); }} options={people.filter((p) => p.role === 'inspector')} renderOption={personOption} renderValue={personValue} placeholder="Head or regular inspector" />
            </Field>
            <Field label="Select physician" required error={err('physician_id')}>
              <SearchSelect value={physician} onChange={(p) => { setPhysician(p); clear('physician_id'); }} options={people.filter((p) => p.role === 'physician')} renderOption={personOption} renderValue={personValue} placeholder="City health officer" />
            </Field>
          </div>
        </Card>

        <div>
          <p className="mb-1 text-[13.5px] font-medium">Business logo</p>
          <label className="flex aspect-square cursor-pointer flex-col items-center justify-center rounded-md border-2 border-dashed border-line bg-card text-center text-[13px] text-muted hover:border-brand">
            {logoUrl ? <img src={logoUrl} alt="Business logo" className="h-full w-full rounded-lg object-contain p-2" /> : <><ImagePlus size={26} className="mb-1" />Click to add<br />(optional)</>}
            <input type="file" accept="image/png,image/jpeg,image/webp" className="sr-only" onChange={(e) => setLogo(e.target.files?.[0] || null)} />
          </label>
          {err('logo') && <p className="mt-1 text-[12px] text-red">{err('logo')}</p>}
        </div>
      </div>

      {showDetails && (
        <div className="mt-8 grid gap-8 xl:grid-cols-2">
          <Card title="Business address">
            <div className="grid gap-3.5 sm:grid-cols-2">
              {['street', 'barangay', 'city', 'province'].map((k) => (
                <AddressInput key={k} label={k[0].toUpperCase() + k.slice(1)} required={k === 'barangay'} disabled={!editable} value={biz[k]} error={err(k)}
                  options={k === 'barangay' ? barangayOptions : meta?.address_options?.[ADDRESS_OPTION_KEY[k]] || []}
                  onChange={(v) => { setBiz((b) => ({ ...b, [k]: v })); clear(k); }} />
              ))}
            </div>
            {/* {editable && (
              <div className="mt-4"><p className="mb-1 text-[13.5px] font-medium">Map pin</p>
                <LocationPicker latitude={biz.latitude} longitude={biz.longitude} onChange={(la, lo) => setBiz((b) => ({ ...b, latitude: la, longitude: lo }))} height={190} /></div>
            )} */}
            {!renewal && employees.length > 0 && (
              <p className="mt-3.5 flex items-center gap-2 rounded-md bg-brand-light px-3 py-2 text-[13px] text-brand-dark"><Users size={15} /> {employees.length} employee{employees.length > 1 ? 's' : ''} from SCIMS will be added to this establishment.</p>
            )}
          </Card>

          <Card title="Receipt information">
            <div className="rows">
              <Field label="Official receipt no." required error={err('or_no')} hint="Up to 11 characters"><Input maxLength={11} value={receipt.or_no} onChange={setR('or_no')} /></Field>
              <Field label="Official receipt amount" required error={err('or_amount')}><Input type="number" min="0" step="0.01" value={receipt.or_amount} onChange={setR('or_amount')} /></Field>
              <Field label="Official receipt date" required error={err('or_date')}><Input type="date" value={receipt.or_date} onChange={setR('or_date')} /></Field>
              {/* <Field label="Cedula no." error={err('cedula_no')} hint="Optional, up to 11 characters"><Input maxLength={11} value={receipt.cedula_no} onChange={setR('cedula_no')} /></Field>
              <Field label="Cedula amount" error={err('cedula_amount')}><Input type="number" min="0" step="0.01" value={receipt.cedula_amount} onChange={setR('cedula_amount')} /></Field>
              <Field label="Cedula date" error={err('cedula_date')}><Input type="date" value={receipt.cedula_date} onChange={setR('cedula_date')} /></Field> */}
            </div>
          </Card>
        </div>
      )}
    </form>
  );
}
