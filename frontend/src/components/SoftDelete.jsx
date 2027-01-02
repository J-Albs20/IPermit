import { useState } from 'react';
import { useNavigate } from 'react-router-dom';
import api, { errorMessage } from '../lib/api';
import { useAuth } from '../context/AuthContext';
import { Button, Modal, useToast } from './ui';

export function DeleteEstablishment({ id, name }) {
  const { isAdmin } = useAuth();
  const toast = useToast();
  const navigate = useNavigate();
  const [open, setOpen] = useState(false);
  const [busy, setBusy] = useState(false);
  if (!isAdmin) return null;

  const remove = async () => {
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
      <Button variant="secondary" onClick={() => setOpen(true)}>Delete</Button>
      {open && (
        <Modal title="Delete establishment" onClose={() => setOpen(false)}
          footer={<><Button variant="secondary" onClick={() => setOpen(false)}>Cancel</Button><Button loading={busy} onClick={remove}>Delete</Button></>}>
          <p>Delete <b>{name}</b>? Its records are kept, and an admin can restore it.</p>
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
              <li key={e.id} className="flex items-center justify-between gap-3 border-b border-line py-2">
                <span>{e.business_name}</span>
                <Button size="sm" variant="secondary" loading={restoring === e.id} disabled={restoring !== null} onClick={() => restore(e.id)}>{restoring === e.id ? 'Restoring…' : 'Restore'}</Button>
              </li>
            ))}
          </ul>
        </Modal>
      )}
    </>
  );
}
