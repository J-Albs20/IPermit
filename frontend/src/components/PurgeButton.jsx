import { useState } from 'react';
import api, { errorMessage } from '../lib/api';
import { Button, Input, useToast } from './ui';

export default function PurgeButton({ id, name, onDone }) {
  const toast = useToast();
  const [asking, setAsking] = useState(false);
  const [typed, setTyped] = useState('');
  const [busy, setBusy] = useState(false);

  const purge = async () => {
    setBusy(true);
    try {
      await api.delete(`/deleted-establishments/${id}`);
      toast('Deleted permanently.');
      onDone();
    } catch (x) {
      toast(errorMessage(x), 'error');
      setBusy(false);
    }
  };

  if (!asking) return <Button size="sm" variant="danger" onClick={() => setAsking(true)}>Delete permanently</Button>;

  return (
    <div className="w-full">
      <p className="mb-1 text-[13px]">This cannot be undone. Type <b>DELETE</b> to erase <b>{name}</b> and its records. Employees and health certificates are kept.</p>
      <div className="flex gap-2">
        <Input value={typed} onChange={(ev) => setTyped(ev.target.value)} aria-label="Type DELETE to confirm" placeholder="DELETE" autoComplete="off" />
        <Button size="sm" variant="secondary" disabled={busy} onClick={() => { setAsking(false); setTyped(''); }}>Cancel</Button>
        <Button size="sm" variant="danger" loading={busy} disabled={busy || typed.trim() !== 'DELETE'} onClick={purge}>Erase</Button>
      </div>
    </div>
  );
}
