import PurgeButton from './PurgeButton';
import { useState } from 'react';
import { useNavigate } from 'react-router-dom';
import api, { errorMessage } from '../lib/api';
import { useAuth } from '../context/AuthContext';
import { Button, Input, Modal, useToast } from './ui';

export function DeleteEstablishment({ id, name }) {
  const { isAdmin } = useAuth();
  const toast = useToast();
  const navigate = useNavigate();
  const [open, setOpen] = useState(false);
  const [busy, setBusy] = useState(false);
  const [typed, setTyped] = useState('');
  const confirmed = typed.trim() === 'DELETE';
  const close = () => { setOpen(false); setTyped(''); };
  if (!isAdmin) return null;

  const remove = async () => {
    if (!confirmed || busy) return;
    setBusy(true);
    try {
      await api.delete(`/establishments/${id}`);
      toast('Moved to Deleted items.');
      navigate('/permits');
    } catch (x) {
      toast(errorMessage(x), 'error');
      setBusy(false);
    }
  };

  return (
    <>
      <Button variant="danger" onClick={() => setOpen(true)}>Delete</Button>
      {open && (
        <Modal title="Delete establishment" onClose={close}
          footer={<><Button variant="secondary" onClick={close}>Cancel</Button><Button variant="danger" loading={busy} disabled={!confirmed || busy} onClick={remove}>Delete</Button></>}>
          <p>Delete <b>{name}</b> and its related records? An admin can restore them.</p>
          <p className="mb-1 mt-3 text-[13px]">Type <b>DELETE</b> to confirm.</p>
          <Input value={typed} onChange={(ev) => setTyped(ev.target.value)} onKeyDown={(ev) => { if (ev.key === 'Enter') remove(); }}
            placeholder="DELETE" aria-label="Type DELETE to confirm" autoComplete="off" />
        </Modal>
      )}
    </>
  );
}

export function DeletedEstablishments() {
  const { isAdmin } = useAuth();
  const toast = useToast();
  const [rows, setRows] = useState(null); // null = closed
  const [restoring, setRestoring] = useState(null);
  if (!isAdmin) return null;

  const show = () => api.get('/deleted-establishments')
    .then((r) => setRows(r.data))
    .catch((x) => toast(errorMessage(x), 'error'));

  const restore = async (id) => {
    setRestoring(id);
    try {
      await api.post(`/deleted-establishments/${id}/restore`);
      window.location.reload();
    } catch (x) {
      setRestoring(null);
      toast(errorMessage(x), 'error');
    }
  };

  return (
    <>
      <Button variant="secondary" onClick={show}>Deleted items</Button>
      {rows && (
        <Modal title="Deleted establishments" onClose={() => setRows(null)}
          footer={<Button variant="secondary" onClick={() => setRows(null)}>Close</Button>}>
          {!rows.length && <p>Nothing has been deleted.</p>}
          <ul>
            {rows.map((e) => (
              <li key={e.id} className="flex flex-wrap items-center justify-between gap-3 border-b border-line py-2">
                <span>{e.business_name}</span>
                <Button size="sm" variant="secondary" loading={restoring === e.id} disabled={restoring !== null} onClick={() => restore(e.id)}>{restoring === e.id ? 'Restoring…' : 'Restore'}</Button>
                <PurgeButton id={e.id} name={e.business_name} onDone={() => setRows((list) => list.filter((x) => x.id !== e.id))} />
              </li>
            ))}
          </ul>
        </Modal>
      )}
    </>
  );
}
