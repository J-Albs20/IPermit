import { useCallback, useEffect, useState } from 'react';
import { useNavigate, useParams } from 'react-router-dom';
import { ArrowLeft, Pencil, Plus, Printer, RefreshCw, Moon } from 'lucide-react';
import api, { errorMessage, fieldErrors } from '../lib/api';
import { DeleteEstablishment } from '../components/SoftDelete';
import { useAuth } from '../context/AuthContext';
import { useMeta } from '../context/MetaContext';
import { Button, Card, ClassBadge, ClickRow, Confirm, Empty, Field, Input, Modal, RowMenu, Select, StandardBadge, StatusBadge, StatusDot, StatusLegend, Td, Th, useToast } from '../components/ui';
import PrintMenu from '../components/PrintMenu';
import InspectionModal from '../components/InspectionModal';
import LocationPicker from '../components/LocationPicker';
import { fmtDate, money, ordinal } from '../lib/format';
import { printHealthCards, printInspectionForm, printOrder, printPermitById, printPermits } from '../lib/printActions';
import { fetchBarangays } from '../lib/psgc';
import { DetailSkeleton } from '../components/Skeletons';

const TABS = ['Employees', 'Permits', 'Inspections', 'Sanitary orders'];

export default function EstablishmentDetails() {
  const { id } = useParams();
  const { meta } = useMeta();
  const { isAdmin } = useAuth();
  const toast = useToast();
  const navigate = useNavigate();
  const [e, setE] = useState(null);
  const [tab, setTab] = useState('Employees');
  const [modal, setModal] = useState(null); // 'edit' | {delete: permit}
  const [syncing, setSyncing] = useState(false);
  const [inspection, setInspection] = useState(null);

  const load = useCallback(() => api.get(`/establishments/${id}`).then((r) => setE(r.data)).catch((x) => toast(errorMessage(x), 'error')), [id, toast]);
  useEffect(() => { load(); }, [load]);

  if (!e || !meta) return <DetailSkeleton />;
  const permit = e.permit;

  const sync = async () => {
    setSyncing(true);
    try { const { data } = await api.post(`/establishments/${id}/employees-sync`); toast(`${data.count} employees synced from SCIMS.`); load(); }
    catch (x) { toast(errorMessage(x), 'error'); } finally { setSyncing(false); }
  };

  const loadInspection = async (i) => (await api.get(`/inspections/${i.id}`)).data;
  const fullInspection = async (i) => printInspectionForm(toast, meta, await loadInspection(i));
  const viewInspection = async (i) => { try { setInspection(await loadInspection(i)); } catch (x) { toast(errorMessage(x), 'error'); } };
  const fullOrder = async (o) => { const { data } = await api.get(`/sanitary-orders/${o.id}`); printOrder(toast, meta, data); };

  return (
    <>
      <button onClick={() => navigate('/permits')} className="mb-3 flex items-center gap-1.5 text-[13px] font-semibold text-brand hover:underline"><ArrowLeft size={15} /> Sanitary permits</button>

      <div className="mb-6 border-b border-line pb-6">
        <div className="flex flex-wrap items-start gap-4">
          <div className="flex h-20 w-20 shrink-0 items-center justify-center overflow-hidden rounded-md border border-line bg-card text-[12px] text-muted">
            {e.logo_url ? <img src={e.logo_url} alt="" className="h-full w-full object-contain" /> : 'No logo'}
          </div>
          <div className="min-w-0 flex-1">
            <div className="flex flex-wrap items-center gap-2"><h1 className="text-[30px]">{e.business_name}</h1><ClassBadge value={e.classification} /><StatusBadge status={permit?.status} />{e.night_shift && <span className="inline-flex items-center gap-1 rounded-full bg-violet-100 px-2.5 py-0.5 text-[12px] font-semibold text-violet-800"><Moon size={12} />Night shift</span>}</div>
            <p className="text-[13.5px] text-muted">Entity no. {e.entity_no}{e.etracs_id ? `, Etracs ID ${e.etracs_id}` : ''}</p>
            <dl className="mt-2 grid gap-x-8 gap-y-1 text-[13.5px] sm:grid-cols-2">
              <div><dt className="inline font-semibold">Owner: </dt><dd className="inline">{e.owner_name || '—'}</dd></div>
              <div><dt className="inline font-semibold">Nature of business: </dt><dd className="inline">{e.nature_of_business || '—'}</dd></div>
              <div className="sm:col-span-2"><dt className="inline font-semibold">Address: </dt><dd className="inline">{e.full_address || '—'}</dd></div>
              <div><dt className="inline font-semibold">Latest permit: </dt><dd className="inline">{permit ? `${permit.permit_no} (valid until ${fmtDate(permit.expires_at)})` : 'None'}</dd></div>
              <div><dt className="inline font-semibold">Map pin: </dt><dd className="inline">{e.latitude != null ? 'Set' : 'Not set'}</dd></div>
            </dl>
          </div>
          {e.photo_url
            ? <a href={e.photo_url} target="_blank" rel="noreferrer" title="Photo taken by the inspector. Click to enlarge." className="block h-24 w-36 shrink-0 overflow-hidden rounded-md border border-line"><img src={e.photo_url} alt={`Photo of ${e.business_name}`} className="h-full w-full object-cover" /></a>
            : !e.logo_url && <div className="flex h-24 w-36 shrink-0 items-center justify-center rounded-md border border-dashed border-line px-2 text-center text-[12px] text-muted">No photo yet. The inspector takes it when the inspection starts.</div>}
          <div className="flex flex-wrap gap-2">
            <DeleteEstablishment id={e.id} name={e.business_name} />
            <Button variant="secondary" icon={Pencil} onClick={() => setModal('edit')}>Edit</Button>
            <Button variant="secondary" icon={Printer} disabled={!permit} onClick={() => printPermits(toast, meta, [e.id])}>Sanitary permit</Button>
            <PrintMenu label="All health cards" disabled={!e.employees.length} onPrint={(side) => printHealthCards(toast, meta, { establishmentIds: [e.id], side }).then(load)} />
          </div>
        </div>
      </div>

      <div className="mb-4 flex gap-1 border-b border-line" role="tablist">
        {TABS.map((t) => (
          <button key={t} role="tab" aria-selected={tab === t} onClick={() => setTab(t)}
            className={`-mb-px border-b-[3px] px-4 py-2.5 text-[14.5px] font-medium ${tab === t ? 'border-brand text-ink' : 'border-transparent text-muted hover:text-ink'}`}>{t}</button>
        ))}
      </div>

      {tab === 'Employees' && (
        <Card title={`Employees (${e.employees.length})`} bodyClass="p-0" actions={<div className="flex gap-2">
          <Button variant="secondary" size="sm" icon={RefreshCw} loading={syncing} onClick={sync}>Sync from SCIMS</Button>
          <Button size="sm" icon={Plus} onClick={() => navigate(`/health-cards/new?establishment=${e.id}`, { state: { back: { to: `/permits/${e.id}`, label: e.business_name } } })}>Add employee</Button></div>}>
          {e.employees.length === 0 ? <Empty>No employees listed yet.</Empty> : (
            <table><thead><tr><Th className="w-[130px] hidden md:table-cell">Entity no.</Th><Th>Name of employee</Th><Th className="hidden sm:table-cell">Occupation</Th><Th className="w-[110px] hidden lg:table-cell">Status</Th><Th className="w-[150px] hidden xl:table-cell">Type of employment</Th><Th className="w-[150px] hidden md:table-cell">Health certificate</Th><Th className="w-12"><span className="sr-only">Actions</span></Th></tr></thead>
              <tbody>{e.employees.map((m) => {
                const view = () => (m.health_card
                  ? navigate(`/health-cards/${m.health_card.id}`, { state: { back: { to: `/permits/${e.id}`, label: e.business_name } } })
                  : setModal({ issueFor: m }));
                return (
                  <ClickRow key={m.id} label={`View health certificate of ${m.full_name}`} onOpen={view}>
                    <Td className="hidden md:table-cell">{m.entity_no}</Td><Td className="font-semibold text-ink">{m.full_name}</Td><Td className="hidden sm:table-cell">{m.occupation || '—'}</Td><Td className="hidden lg:table-cell">{m.employment_status || '—'}</Td><Td className="hidden xl:table-cell">{m.employment_type || '—'}</Td>
                    <Td className="hidden md:table-cell">{m.health_card ? <span className="text-green">{m.health_card.hc_no}</span> : <span className="text-muted">Not issued</span>}</Td>
                    <Td className="!px-1 text-right"><RowMenu label={`Actions for ${m.full_name}`} items={[
                      { label: m.health_card ? 'View health certificate' : 'Issue health certificate', onClick: view },
                      { label: 'Print health card', onClick: () => printHealthCards(toast, meta, { employeeIds: [m.id] }).then(load) },
                      { label: 'Remove employee', danger: true, onClick: () => setModal({ removeEmployee: m }) }]} /></Td></ClickRow>);
              })}</tbody></table>
          )}
        </Card>
      )}

      {tab === 'Permits' && (
        <Card title="Permit history" bodyClass="p-0" actions={<div className="flex items-center gap-4"><StatusLegend /><Button size="sm" icon={Plus} onClick={() => navigate('/permits/new')}>New or renewal</Button></div>}>
          <table><thead><tr><Th className="w-[150px]">Permit no.</Th><Th className="w-[110px] hidden sm:table-cell">Application</Th><Th className="w-[118px] hidden md:table-cell">Issued</Th><Th className="w-[118px]">Valid until</Th><Th className="hidden lg:table-cell">Receipt</Th><Th className="w-[78px] text-center">Status</Th><Th className="w-12"><span className="sr-only">Actions</span></Th></tr></thead>
            <tbody>{e.permits.map((p) => (
              <tr key={p.id}><Td className="font-semibold">{p.permit_no}</Td><Td className="hidden sm:table-cell">{p.application_type}</Td><Td className="hidden md:table-cell">{fmtDate(p.issued_at)}</Td><Td>{fmtDate(p.expires_at)}</Td>
                <Td className="hidden lg:table-cell">{p.or_no ? `${p.or_no}, ${money(p.or_amount)}` : '—'}</Td><Td className="text-center"><StatusDot status={p.status} /></Td>
                <Td className="!px-1 text-right"><RowMenu label={`Actions for permit ${p.permit_no}`} items={[
                  { label: 'Print', onClick: () => printPermitById(toast, meta, p.id) },
                  isAdmin && { label: 'Delete permit', danger: true, onClick: () => setModal({ deletePermit: p }) }]} /></Td></tr>))}</tbody></table>
        </Card>
      )}

      {tab === 'Inspections' && (
        <Card title="Inspections" bodyClass="p-0" actions={<Button size="sm" icon={Plus} onClick={() => navigate(`/inspections/new?establishment=${e.id}`)}>New inspection</Button>}>
          {e.inspections.length === 0 ? <Empty>No inspections yet.</Empty> : (
            <table><thead><tr><Th className="w-[118px]">Date</Th><Th className="hidden sm:table-cell">Inspector</Th><Th className="w-[136px]">Result</Th><Th className="hidden md:table-cell">Violations</Th><Th className="w-12"><span className="sr-only">Actions</span></Th></tr></thead>
              <tbody>{e.inspections.map((i) => (
                <ClickRow key={i.id} label={`Open inspection of ${fmtDate(i.inspected_on)}`} onOpen={() => viewInspection(i)}>
                  <Td>{fmtDate(i.inspected_on)}</Td><Td className="hidden sm:table-cell">{i.inspector?.full_name || '—'}</Td><Td>{i.status === 'pending' ? <span className="inline-block rounded-sm border-[1.5px] border-brand px-2 py-px text-[12.5px] font-semibold text-brand">Scheduled</span> : <StandardBadge standard={i.standard} rating={i.rating} compact />}</Td>
                  <Td className="hidden md:table-cell">{i.status === 'pending' ? 'Not done yet' : i.items_count ? `${i.items_count} item(s) not complied` : i.violations || '—'}</Td>
                  <Td className="!px-1 text-right"><RowMenu label="Inspection actions" items={[
                    { label: 'View details', onClick: () => viewInspection(i) },
                    i.status !== 'pending' && { label: 'Edit inspection', onClick: () => navigate(`/inspections/${i.id}/edit`) },
                    i.status !== 'pending' && e.classification === 'food' && { label: 'Print form', onClick: () => fullInspection(i) }]} /></Td></ClickRow>))}</tbody></table>)}
        </Card>
      )}

      {tab === 'Sanitary orders' && (
        <Card title="Sanitary orders" bodyClass="p-0" actions={<Button size="sm" icon={Plus} onClick={() => navigate(`/orders/new?establishment=${e.id}`)}>New order</Button>}>
          {e.sanitary_orders.length === 0 ? <Empty>No sanitary orders.</Empty> : (
            <table><thead><tr><Th className="w-[130px]">Order</Th><Th>Inspected</Th><Th>Processed</Th><Th className="w-12"><span className="sr-only">Actions</span></Th></tr></thead>
              <tbody>{e.sanitary_orders.map((o) => (
                <ClickRow key={o.id} label={`Open ${ordinal(o.sequence)} sanitary order`} onOpen={() => navigate(`/orders/${o.id}/edit`)}>
                  <Td className="font-semibold">{ordinal(o.sequence)} order</Td><Td>{fmtDate(o.inspected_on)}</Td><Td>{fmtDate(o.processed_on)}</Td>
                  <Td className="!px-1 text-right"><RowMenu label="Order actions" items={[
                    { label: 'Open', onClick: () => navigate(`/orders/${o.id}/edit`) },
                    { label: 'Print', onClick: () => fullOrder(o) }]} /></Td></ClickRow>))}</tbody></table>)}
        </Card>
      )}

      {inspection && <InspectionModal inspection={inspection} onClose={() => setInspection(null)} onChanged={load} />}
      {modal === 'edit' && <EditModal e={e} onClose={() => setModal(null)} onSaved={() => { setModal(null); load(); }} />}
      {modal?.issueFor && <Confirm title="Issue health certificate" confirmLabel="Issue" message={`${modal.issueFor.full_name} has no health certificate for ${new Date().getFullYear()} yet. Issue one now?`} onClose={() => setModal(null)}
        onConfirm={async () => { const { data } = await api.post(`/establishments/${e.id}/employees/${modal.issueFor.id}/health-card`); setModal(null); toast(`Health certificate ${data.card.hc_no} issued.`); navigate(`/health-cards/${data.card.id}`, { state: { back: { to: `/permits/${e.id}`, label: e.business_name } } }); }} />}
      {modal?.removeEmployee && <Confirm title="Remove employee" message={`Remove ${modal.removeEmployee.full_name} from this establishment? Their health cards are removed too.`} confirmLabel="Remove"
        onClose={() => setModal(null)} onConfirm={async () => { await api.delete(`/establishments/${e.id}/employees/${modal.removeEmployee.id}`); setModal(null); load(); }} />}
      {modal?.deletePermit && <Confirm title="Delete permit" message={`Delete permit ${modal.deletePermit.permit_no}? This cannot be undone.`}
        onClose={() => setModal(null)} onConfirm={async () => { await api.delete(`/permits/${modal.deletePermit.id}`); setModal(null); load(); toast('Permit deleted.'); }} />}
    </>
  );
}

function EditModal({ e, onClose, onSaved }) {
  const toast = useToast();
  const [f, setF] = useState({ business_name: e.business_name, owner_name: e.owner_name || '', etracs_id: e.etracs_id || '', nature_of_business: e.nature_of_business || '', classification: e.classification, street: e.street || '', barangay: e.barangay || '', city: e.city || '', province: e.province || '', latitude: e.latitude, longitude: e.longitude, night_shift: !!e.night_shift });
  const [brgys, setBrgys] = useState([]); const [busy, setBusy] = useState(false); const [errors, setErrors] = useState({});
  useEffect(() => { fetchBarangays().then(setBrgys); }, []);
  const set = (k) => (ev) => setF((x) => ({ ...x, [k]: ev.target.value }));
  const opts = f.barangay && !brgys.includes(f.barangay) ? [f.barangay, ...brgys] : brgys;
  const save = async () => {
    setBusy(true);
    try { await api.patch(`/establishments/${e.id}`, f); toast('Details saved.'); onSaved(); }
    catch (x) { setErrors(fieldErrors(x)); toast(errorMessage(x), 'error'); } finally { setBusy(false); }
  };
  return (
    <Modal wide title="Edit establishment" onClose={onClose} footer={<><Button variant="secondary" onClick={onClose}>Cancel</Button><Button loading={busy} onClick={save}>Save</Button></>}>
      <div className="grid gap-3.5 sm:grid-cols-2">
        <Field label="Name of establishment" error={errors.business_name}><Input value={f.business_name} onChange={set('business_name')} /></Field>
        <Field label="Owner / manager"><Input value={f.owner_name} onChange={set('owner_name')} /></Field>
        <Field label="Nature of business"><Input value={f.nature_of_business} onChange={set('nature_of_business')} /></Field>
        <Field label="Type of establishment"><Select value={f.classification} onChange={set('classification')}><option value="food">Food</option><option value="non_food">Non-food</option></Select></Field>
        <Field label="Night shift"><span className="flex items-center gap-2 py-1.5 text-[14px]"><input type="checkbox" className="h-4 w-4 accent-brand" checked={!!f.night_shift} onChange={(ev) => setF((x) => ({ ...x, night_shift: ev.target.checked }))} />Operates at night</span></Field>
        <Field label="Street"><Input value={f.street} onChange={set('street')} /></Field>
        <Field label="Barangay">{opts.length ? <Select value={f.barangay} onChange={set('barangay')}><option value="">Select…</option>{opts.map((b) => <option key={b}>{b}</option>)}</Select> : <Input value={f.barangay} onChange={set('barangay')} />}</Field>
        <Field label="City"><Input value={f.city} onChange={set('city')} /></Field>
        <Field label="Province"><Input value={f.province} onChange={set('province')} /></Field>
        <div className="sm:col-span-2"><p className="mb-1 text-[12.5px] font-semibold">Map pin</p><LocationPicker latitude={f.latitude} longitude={f.longitude} onChange={(la, lo) => setF((x) => ({ ...x, latitude: la, longitude: lo }))} /></div>
      </div>
    </Modal>
  );
}
