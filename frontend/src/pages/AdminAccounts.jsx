import { useCallback, useEffect, useMemo, useState } from 'react';
import { Plus, Search } from 'lucide-react';
import api, { errorMessage, fieldErrors } from '../lib/api';
import { useAuth } from '../context/AuthContext';
import { Button, Card, ClickRow, Confirm, Empty, Field, Input, Modal, PageHeader, RowMenu, Select, Td, Th, useToast } from '../components/ui';
import { TableSkeleton } from '../components/Skeletons';

const ROLE = { admin: 'Administrator', staff: 'Office staff', inspector: 'Inspector (mobile app)' };
const ROLE_NOTE = {
  admin: 'Everything, including deleting records and managing accounts and personnel.',
  staff: 'Day-to-day work on the office web app. Cannot delete records or manage accounts.',
  inspector: 'Signs in on the mobile app only, as one of the inspectors in the personnel list.',
};

const Pill = ({ on, children }) => (
  <span className={`inline-block rounded-full px-2.5 py-0.5 text-[12px] font-semibold ${on ? 'bg-brand-light text-brand-dark' : 'bg-bg text-muted ring-1 ring-line'}`}>{children}</span>
);

export default function AdminAccounts() {
  const { user: me } = useAuth();
  const toast = useToast();
  const [rows, setRows] = useState(null);
  const [q, setQ] = useState('');
  const [role, setRole] = useState('');
  const [modal, setModal] = useState(null);

  const load = useCallback(() => api.get('/admin/accounts').then((r) => setRows(r.data.data)).catch((e) => toast(errorMessage(e), 'error')), [toast]);
  useEffect(() => { load(); }, [load]);

  const shown = useMemo(() => (rows || []).filter((u) => (!role || u.role === role)
    && (!q.trim() || `${u.name} ${u.email}`.toLowerCase().includes(q.trim().toLowerCase()))), [rows, q, role]);

  const setActive = async (u, is_active) => {
    try {
      await api.put(`/admin/accounts/${u.id}`, { name: u.name, email: u.email, role: u.role, personnel_id: u.personnel_id, is_active });
      toast(is_active ? 'Account enabled.' : 'Account disabled. It was signed out everywhere.');
      load();
    } catch (e) { toast(errorMessage(e), 'error'); }
  };

  return (
    <>
      <PageHeader title="Accounts" subtitle="Everyone who can sign in: the administrator, the office staff and the inspectors of the mobile app."
        actions={<Button icon={Plus} onClick={() => setModal({ edit: { name: '', email: '', role: 'staff', personnel_id: '', is_active: true, password: '' } })}>Add account</Button>} />
      <Card bodyClass="p-0">
        <div className="grid gap-2 border-b border-line p-3 sm:grid-cols-2 lg:grid-cols-4">
          <div className="relative"><Search size={15} className="absolute left-3 top-3 text-muted" /><Input className="pl-9" placeholder="Search name or email" value={q} onChange={(e) => setQ(e.target.value)} aria-label="Search" /></div>
          <Select value={role} onChange={(e) => setRole(e.target.value)} aria-label="Role"><option value="">All roles</option>{Object.entries(ROLE).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</Select>
        </div>
        {!rows ? <TableSkeleton cols={5} rows={6} trail /> : shown.length === 0 ? <Empty>No accounts found.</Empty> : (
          <table>
            <thead><tr>
              <Th>Name</Th><Th className="hidden md:table-cell">Email</Th><Th className="hidden w-[190px] sm:table-cell">Role</Th>
              <Th className="hidden lg:table-cell">Linked inspector</Th><Th className="w-[110px]">Status</Th><Th className="w-12"><span className="sr-only">Actions</span></Th>
            </tr></thead>
            <tbody>{shown.map((u) => {
              const mine = u.id === me?.id;
              return (
                <ClickRow key={u.id} label={`Edit ${u.name}`} onOpen={() => setModal({ edit: { ...u, personnel_id: u.personnel_id || '', password: '' } })}>
                  <Td className="font-semibold text-ink">{u.name}{mine && <span className="ml-2 text-[12px] font-normal text-muted">(you)</span>}<span className="block truncate text-[12.5px] font-normal text-muted md:hidden">{ROLE[u.role]} · {u.email}</span></Td>
                  <Td className="hidden md:table-cell">{u.email}</Td>
                  <Td className="hidden sm:table-cell">{ROLE[u.role]}</Td>
                  <Td className="hidden lg:table-cell">{u.role === 'inspector' ? (u.personnel?.full_name || <span className="text-red">Not linked</span>) : '—'}</Td>
                  <Td><Pill on={u.is_active}>{u.is_active ? 'Active' : 'Disabled'}</Pill></Td>
                  <Td className="!px-1 text-right"><RowMenu label={`Actions for ${u.name}`} items={[
                    { label: 'Edit', onClick: () => setModal({ edit: { ...u, personnel_id: u.personnel_id || '', password: '' } }) },
                    u.is_active ? { label: 'Disable', disabled: mine, onClick: () => setActive(u, false) } : { label: 'Enable', onClick: () => setActive(u, true) },
                    { label: 'Delete', danger: true, disabled: mine, onClick: () => setModal({ remove: u }) },
                  ]} /></Td>
                </ClickRow>);
            })}</tbody>
          </table>)}
      </Card>
      {modal?.edit && <AccountModal account={modal.edit} isMe={modal.edit.id === me?.id} onClose={() => setModal(null)} onSaved={() => { setModal(null); load(); }} />}
      {modal?.remove && <Confirm title="Delete account" confirmLabel="Delete" message={`Delete the account of ${modal.remove.name}? They are signed out at once and can no longer sign in. If it is linked to records, disable it instead.`}
        onClose={() => setModal(null)}
        onConfirm={async () => { try { await api.delete(`/admin/accounts/${modal.remove.id}`); toast('Account deleted.'); load(); } catch (e) { toast(errorMessage(e), 'error'); } setModal(null); }} />}
    </>
  );
}

function AccountModal({ account, isMe, onClose, onSaved }) {
  const toast = useToast();
  const [f, setF] = useState(account);
  const [inspectors, setInspectors] = useState([]);
  const [busy, setBusy] = useState(false);
  const [errors, setErrors] = useState({});
  const editing = !!f.id;
  const set = (k) => (e) => { setF((x) => ({ ...x, [k]: e.target.value })); setErrors((x) => ({ ...x, [k]: undefined })); };

  useEffect(() => { api.get('/personnel', { params: { role: 'inspector' } }).then((r) => setInspectors(r.data.data)).catch(() => {}); }, []);

  const save = async () => {
    const v = {};
    if (!f.name.trim()) v.name = 'Enter the name.';
    if (!/^\S+@\S+\.\S+$/.test(f.email.trim())) v.email = 'Enter a valid email address.';
    if (!editing && f.password.length < 8) v.password = 'The password needs at least 8 characters.';
    if (editing && f.password && f.password.length < 8) v.password = 'The password needs at least 8 characters.';
    if (f.role === 'inspector' && !f.personnel_id) v.personnel_id = 'Choose the inspector this account belongs to.';
    if (Object.keys(v).length) { setErrors(v); return; }

    setBusy(true);
    const body = { name: f.name.trim(), email: f.email.trim(), role: f.role, personnel_id: f.role === 'inspector' ? Number(f.personnel_id) : null, is_active: !!f.is_active };
    if (f.password) body.password = f.password;
    try {
      editing ? await api.put(`/admin/accounts/${f.id}`, body) : await api.post('/admin/accounts', body);
      toast(editing ? 'Account saved.' : 'Account created.');
      onSaved();
    } catch (x) { setErrors(fieldErrors(x)); toast(errorMessage(x), 'error'); } finally { setBusy(false); }
  };

  return (
    <Modal title={editing ? 'Edit account' : 'Add account'} onClose={onClose}
      footer={<><Button variant="secondary" onClick={onClose}>Cancel</Button><Button loading={busy} onClick={save}>Save</Button></>}>
      <div className="grid gap-3.5">
        <Field label="Full name" required error={errors.name}><Input value={f.name} onChange={set('name')} /></Field>
        <Field label="Email (used to sign in)" required error={errors.email}><Input type="email" value={f.email} onChange={set('email')} autoComplete="off" /></Field>
        <Field label="Role" required hint={ROLE_NOTE[f.role]} error={errors.role}>
          <Select value={f.role} onChange={set('role')} disabled={isMe}>{Object.entries(ROLE).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</Select>
        </Field>
        {f.role === 'inspector' && (
          <Field label="Inspector in the personnel list" required error={errors.personnel_id}>
            <Select value={f.personnel_id} onChange={set('personnel_id')}>
              <option value="">Choose an inspector</option>
              {inspectors.map((p) => <option key={p.id} value={p.id}>{p.full_name}{p.account && p.account.id !== f.id ? ' (already has an account)' : ''}</option>)}
            </Select>
          </Field>)}
        <Field label={editing ? 'New password' : 'Password'} required={!editing} error={errors.password} hint={editing ? 'Leave blank to keep the current password. A new password signs the account out everywhere.' : 'At least 8 characters. Tell the person to change it after the first sign in.'}>
          <Input type="password" value={f.password} onChange={set('password')} autoComplete="new-password" />
        </Field>
        <label className="flex items-center gap-2 text-[13.5px]">
          <input type="checkbox" checked={!!f.is_active} disabled={isMe} onChange={(e) => setF((x) => ({ ...x, is_active: e.target.checked }))} />
          Account is active (a disabled account cannot sign in)
        </label>
        {isMe && <p className="text-[12.5px] text-muted">This is your own account, so its role and status cannot be changed here.</p>}
      </div>
    </Modal>
  );
}
