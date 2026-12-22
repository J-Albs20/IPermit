import { useCallback, useEffect, useState } from 'react';
import { Plus } from 'lucide-react';
import api, { errorMessage, fieldErrors } from '../lib/api';
import { useAuth } from '../context/AuthContext';
import { Button, Card, ClickRow, Confirm, Empty, Field, Input, Modal, PageHeader, RowMenu, Select, Td, Th, useToast } from '../components/ui';
import { TableSkeleton } from '../components/Skeletons';

const ROLE = { inspector: 'Sanitary inspector', aide: 'Sanitation aide', physician: 'Physician' };

export default function Personnel() {
  const { isAdmin } = useAuth();
  const toast = useToast();
  const [rows, setRows] = useState(null);
  const [modal, setModal] = useState(null);

  const load = useCallback(() => api.get('/personnel').then((r) => setRows(r.data.data)).catch((e) => toast(errorMessage(e), 'error')), [toast]);
  useEffect(() => { load(); }, [load]);

  return (
    <>
      <PageHeader title="Personnel" subtitle="Managed by the administrator: the inspectors, sanitation aides and physicians offered in the permit, inspection and order forms."
        actions={isAdmin && <Button icon={Plus} onClick={() => setModal({ edit: { full_name: '', entity_no: '', position: '', role: 'inspector', is_head: false } })}>Add personnel</Button>} />
      <Card bodyClass="p-0">
        {!rows ? <TableSkeleton cols={6} rows={6} trail /> : rows.length === 0 ? <Empty>No personnel yet.</Empty> : (
          <table>
            <thead><tr><Th className="w-[140px] hidden md:table-cell">Entity no.</Th><Th>Full name</Th><Th className="hidden sm:table-cell">Position</Th><Th className="w-[170px]">Role</Th><Th className="w-[80px] hidden md:table-cell">Head</Th><Th className="hidden lg:table-cell">Mobile app login</Th>{isAdmin && <Th className="w-12"><span className="sr-only">Actions</span></Th>}</tr></thead>
            <tbody>{rows.map((p) => {
              const edit = () => setModal({ edit: p });
              const Row = isAdmin ? ClickRow : 'tr';
              return (
                <Row key={p.id} {...(isAdmin ? { onOpen: edit, label: `Edit ${p.full_name}` } : {})}>
                  <Td className="hidden md:table-cell">{p.entity_no || '—'}</Td><Td className="font-semibold text-ink">{p.full_name}</Td><Td className="hidden sm:table-cell">{p.position}</Td><Td>{ROLE[p.role]}</Td><Td className="hidden md:table-cell">{p.is_head ? 'Yes' : ''}</Td><Td className="hidden lg:table-cell">{p.role === 'inspector' ? (p.account?.email || <span className="text-muted">None</span>) : ''}</Td>
                  {isAdmin && <Td className="!px-1 text-right"><RowMenu label={`Actions for ${p.full_name}`} items={[{ label: 'Edit', onClick: edit }, { label: 'Remove', danger: true, onClick: () => setModal({ remove: p }) }]} /></Td>}
                </Row>);
            })}</tbody>
          </table>)}
      </Card>
      {modal?.edit && <PersonModal person={modal.edit} onClose={() => setModal(null)} onSaved={() => { setModal(null); load(); }} />}
      {modal?.remove && <Confirm title="Remove personnel" confirmLabel="Remove" message={`Remove ${modal.remove.full_name} from the lists? Past records keep their name.`} onClose={() => setModal(null)}
        onConfirm={async () => { await api.delete(`/personnel/${modal.remove.id}`); setModal(null); load(); }} />}
    </>
  );
}

function PersonModal({ person, onClose, onSaved }) {
  const toast = useToast();
  const [f, setF] = useState(person);
  const [busy, setBusy] = useState(false);
  const [errors, setErrors] = useState({});
  const set = (k) => (e) => setF((x) => ({ ...x, [k]: e.target.value }));
  const save = async () => {
    setBusy(true);
    try { f.id ? await api.put(`/personnel/${f.id}`, f) : await api.post('/personnel', f); toast('Saved.'); onSaved(); }
    catch (x) { setErrors(fieldErrors(x)); toast(errorMessage(x), 'error'); } finally { setBusy(false); }
  };
  return (
    <Modal title={f.id ? 'Edit personnel' : 'Add personnel'} onClose={onClose} footer={<><Button variant="secondary" onClick={onClose}>Cancel</Button><Button loading={busy} onClick={save}>Save</Button></>}>
      <div className="grid gap-3.5">
        <Field label="Full name" required error={errors.full_name}><Input value={f.full_name} onChange={set('full_name')} /></Field>
        <Field label="Entity no." error={errors.entity_no}><Input value={f.entity_no || ''} onChange={set('entity_no')} /></Field>
        <Field label="Position" required error={errors.position}><Input value={f.position} onChange={set('position')} placeholder="e.g. Sanitary Inspector I" /></Field>
        <Field label="Role" required><Select value={f.role} onChange={set('role')}>{Object.entries(ROLE).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</Select></Field>
        <label className="flex items-center gap-2 text-[13.5px]"><input type="checkbox" checked={!!f.is_head} onChange={(e) => setF((x) => ({ ...x, is_head: e.target.checked }))} /> Head (selected by default in forms)</label>
      </div>
    </Modal>
  );
}
