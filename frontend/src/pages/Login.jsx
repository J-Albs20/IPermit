import { useState } from 'react';
import { Navigate, useNavigate } from 'react-router-dom';
import { useAuth } from '../context/AuthContext';
import { Button, Input } from '../components/ui';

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
      <section className="m-3 hidden flex-col items-center justify-center rounded-[28px] border border-line bg-card p-12 text-center lg:flex">
        <div className="flex justify-center">
          <img src="/seal.png" alt="City of San Carlos seal" className="relative z-10 h-48 w-48 rounded-full bg-white object-contain p-2 shadow-lg" />
          <img src="/doh.png" alt="Department of Health logo" onError={(ev) => { ev.currentTarget.onerror = null; ev.currentTarget.src = '/kalusugan.png'; }}
            className="-ml-10 h-48 w-48 rounded-full bg-white object-contain p-2 shadow-lg" />
        </div>
        <h1 className="mt-10 text-[44px] text-ink">Sanitary Station</h1>
        <p className="mt-2 text-[16px] font-medium text-brand">City Health Office, San Carlos City</p>
        <p className="mt-4 max-w-[42ch] text-[15.5px] text-muted">Sanitary permits, health cards, inspections and sanitary orders for the city’s food and non-food establishments.</p>
      </section>
      <section className="flex items-center justify-center bg-bg px-6 py-12">
        <form onSubmit={submit} className="w-full max-w-[360px]">
          <div className="mb-5 flex justify-center lg:hidden">
            <img src="/seal.png" alt="City of San Carlos seal" className="relative z-10 h-24 w-24 rounded-full bg-white object-contain p-1 shadow-md" />
            <img src="/doh.png" alt="Department of Health logo" onError={(ev) => { ev.currentTarget.onerror = null; ev.currentTarget.src = '/kalusugan.png'; }}
              className="-ml-6 h-24 w-24 rounded-full bg-white object-contain p-1 shadow-md" />
          </div>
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
