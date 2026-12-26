import { useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { KeyRound } from 'lucide-react';
import api, { errorMessage, fieldErrors } from '../lib/api';
import { useAuth } from '../context/AuthContext';
import { Button, Card, Field, Input, PageHeader, useToast } from '../components/ui';

/** Choose a new password. Shown at once after signing in with a temporary password, and open to everyone from the sidebar. */
export default function ChangePassword() {
  const { user, updateUser } = useAuth();
  const navigate = useNavigate();
  const toast = useToast();
  const forced = !!user?.must_change_password;
  const [f, setF] = useState({ current_password: '', password: '', password_confirmation: '' });
  const [errors, setErrors] = useState({});
  const [busy, setBusy] = useState(false);
  const set = (k) => (e) => { setF((x) => ({ ...x, [k]: e.target.value })); setErrors((x) => ({ ...x, [k]: undefined })); };

  const submit = async (e) => {
    e.preventDefault();
    const v = {};
    if (!f.current_password) v.current_password = forced ? 'Enter the temporary password you were given.' : 'Enter your current password.';
    if (f.password.length < 10 || !/[A-Za-z]/.test(f.password) || !/\d/.test(f.password)) v.password = 'Use at least 10 characters, with letters and numbers.';
    else if (f.password === f.current_password) v.password = 'The new password must be different from the current one.';
    if (f.password !== f.password_confirmation) v.password_confirmation = 'The two passwords do not match.';
    if (Object.keys(v).length) { setErrors(v); return; }

    setBusy(true);
    try {
      const res = await api.put('/account/password', f);
      updateUser(res.data.user);
      toast('Your password was changed.');
      navigate('/', { replace: true });
    } catch (x) { setErrors(fieldErrors(x)); toast(errorMessage(x), 'error'); } finally { setBusy(false); }
  };

  return (
    <>
      <PageHeader title={forced ? 'Choose your own password' : 'Change password'}
        subtitle={forced ? 'You signed in with a temporary password. Choose a new one that only you know before you continue.' : 'Use a password you do not use anywhere else.'} />
      <Card className="max-w-lg">
        <form onSubmit={submit} className="grid gap-4" noValidate>
          <Field label={forced ? 'Temporary password' : 'Current password'} required error={errors.current_password}>
            <Input type="password" value={f.current_password} onChange={set('current_password')} autoComplete="current-password" autoFocus />
          </Field>
          <Field label="New password" required error={errors.password} hint="At least 10 characters, with letters and numbers.">
            <Input type="password" value={f.password} onChange={set('password')} autoComplete="new-password" />
          </Field>
          <Field label="Type the new password again" required error={errors.password_confirmation}>
            <Input type="password" value={f.password_confirmation} onChange={set('password_confirmation')} autoComplete="new-password" />
          </Field>
          <div><Button type="submit" icon={KeyRound} loading={busy}>Save new password</Button></div>
        </form>
      </Card>
    </>
  );
}
