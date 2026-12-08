import { useState } from 'react';
import { Navigate, useNavigate } from 'react-router-dom';
import { useAuth } from '../context/AuthContext';
import { Button, Input } from '../components/ui';
import StandardScale from '../components/StandardScale';

export default function Login() {
  const { user, signIn } = useAuth();
  const navigate = useNavigate();
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [error, setError] = useState('');
  const [busy, setBusy] = useState(false);

  if (user) return <Navigate to="/" replace />;

  const submit = async (e) => {
    e.preventDefault();
    setBusy(true);
    setError('');
    const res = await signIn(email, password);
    setBusy(false);
    if (res.ok) navigate('/');
    else setError(res.error);
  };

  return (
    <div className="grid min-h-screen lg:grid-cols-[minmax(0,1fr)_minmax(420px,520px)]">
      <section className="hidden flex-col justify-between bg-pine p-12 text-white lg:flex">
        <div>
          <p className="text-[14px] text-white/65">City Health Office, San Carlos City</p>
          <h1 className="mt-2 max-w-[14ch] text-[52px] font-semibold leading-[1.02]">Sanitary Station</h1>
          <p className="mt-4 max-w-[42ch] text-[16px] text-white/75">Sanitary permits, health cards, inspections and sanitary orders for the city’s food and non-food establishments.</p>
        </div>
        <div className="max-w-[460px] rounded-md bg-white p-5 text-ink">
          <p className="mb-3 font-display text-[16px] font-semibold">Sanitation standard</p>
          <StandardScale rating={86} />
        </div>
      </section>
      <section className="flex items-center justify-center bg-bg px-6 py-12">
        <form onSubmit={submit} className="w-full max-w-[360px]">
          <h2 className="text-[28px]">Sign in</h2>
          <p className="mb-6 mt-1 text-[14.5px] text-muted">Use your City Health Office account.</p>
          <label className="mb-4 block"><span className="mb-1 block text-[13.5px] font-medium">Email</span><Input type="email" autoComplete="username" value={email} onChange={(e) => setEmail(e.target.value)} required autoFocus /></label>
          <label className="mb-4 block"><span className="mb-1 block text-[13.5px] font-medium">Password</span><Input type="password" autoComplete="current-password" value={password} onChange={(e) => setPassword(e.target.value)} required /></label>
          {error && <p role="alert" className="mb-3 text-[13.5px] font-medium text-red">{error}</p>}
          <Button type="submit" loading={busy} className="w-full">Sign in</Button>
        </form>
      </section>
    </div>
  );
}
