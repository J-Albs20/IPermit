<?php
/**
 * Red delete buttons, and every Delete / Remove pop-up asks you to type DELETE.
 * Run from the folder that holds backend/ and frontend/:  php add_delete_confirm.php
 * Nothing is changed unless every expected line is found. Running it twice is safe.
 */
$ui = 'frontend/src/components/ui.jsx';
$soft = 'frontend/src/components/SoftDelete.jsx';

$softContent = <<<'EOF'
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

EOF;

if (!is_file($ui)) {
    echo "Nothing was changed.\nMissing file: $ui\n";
    exit(1);
}
$raw = file_get_contents($ui);
$crlf = str_contains($raw, "\r\n");
$text = str_replace("\r\n", "\n", $raw);
$problems = [];

$swap = function (string $pattern, string $replacement) use (&$text, &$problems) {
    $count = preg_match_all($pattern, $text);
    if ($count !== 1) {
        $problems[] = "ui.jsx: expected part not found once: $pattern";
        return;
    }
    $text = preg_replace_callback($pattern, fn($m) => str_replace('$1', $m[1] ?? '', $replacement), $text);
};

if (!str_contains($text, 'needsTyping')) {
    $swap('/  danger: \'[^\']*\',/', "  danger: 'border border-red bg-red text-white hover:opacity-90 disabled:opacity-50',");
    $swap(
        '/(export function Confirm\([^\n]*\n  const \[busy, setBusy\] = useState\(false\);\n)/',
        "$1  const [typed, setTyped] = useState('');\n  const needsTyping = /delete|remove/i.test(confirmLabel);\n"
    );
    $swap('/(export function Confirm\((?:(?!\nexport ).)*?loading=\{busy\}\n)/s', "$1            disabled={busy || (needsTyping && typed.trim() !== 'DELETE')}\n");
    $swap(
        '/(<p className="text-\[14px\] text-ink">\{message\}<\/p>\n)/',
        "$1      {needsTyping && (\n        <>\n          <p className=\"mb-1 mt-3 text-[13px]\">Type <b>DELETE</b> to confirm.</p>\n          <input value={typed} onChange={(e) => setTyped(e.target.value)} placeholder=\"DELETE\" aria-label=\"Type DELETE to confirm\" autoComplete=\"off\"\n            className=\"w-full rounded-md border border-line bg-card px-3 py-2 text-[14px] text-ink\" />\n        </>\n      )}\n"
    );
}

if ($problems) {
    echo "Nothing was changed.\n" . implode("\n", $problems) . "\n";
    exit(1);
}
$new = $crlf ? str_replace("\n", "\r\n", $text) : $text;
if ($new !== $raw) {
    file_put_contents($ui, $new);
    echo "Updated: $ui\n";
}
// The establishment Delete button exists only if soft delete is installed.
if (is_file($soft) && !str_contains(file_get_contents($soft), "typed.trim() === 'DELETE'")) {
    file_put_contents($soft, $softContent);
    echo "Updated: $soft\n";
}
echo "Done.\n";