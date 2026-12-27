import { useState } from 'react';
import { Link, NavLink, useNavigate } from 'react-router-dom';
import { Activity, BookOpen, KeyRound, PlugZap, ScrollText, ClipboardCheck, FileCog, FileText, FileWarning, FolderCog, HeartPulse, LayoutDashboard, LogOut, Map, Menu, ShieldCheck, UserCog, Users, X } from 'lucide-react';
import { useAuth } from '../context/AuthContext';

const NAV = [
  { to: '/', label: 'Dashboard', icon: LayoutDashboard, end: true },
  { to: '/permits', label: 'Sanitary permits', icon: FileText },
  { to: '/health-cards', label: 'Health certificates', icon: HeartPulse },
  { to: '/inspections', label: 'Inspections', icon: ClipboardCheck },
  { to: '/orders', label: 'Sanitary orders', icon: FileWarning },
  { to: '/map', label: 'Map', icon: Map },
  { to: '/reports', label: 'Logbook', icon: BookOpen },
];

// Only the administrator sees these.
const ADMIN_NAV = [
  { to: '/admin', label: 'Admin dashboard', icon: ShieldCheck, end: true },
  { to: '/admin/accounts', label: 'Accounts', icon: UserCog },
  { to: '/admin/activity', label: 'Account activity', icon: Activity },
  { to: '/admin/audit', label: 'Audit log', icon: ScrollText },
  { to: '/admin/scims', label: 'SCIMS test', icon: PlugZap },
  { to: '/personnel', label: 'Personnel', icon: Users },
  { to: '/admin/formats', label: 'Document formats', icon: FileCog },
  { to: '/admin/documents', label: 'Document records', icon: FolderCog },
];

function NavItem({ to, label, icon: Icon, end, onNavigate }) {
  return (
    <NavLink
      to={to}
      end={end}
      onClick={onNavigate}
      className={({ isActive }) =>
        `relative mb-0.5 flex items-center gap-3 rounded-md px-3 py-2.5 text-[14.5px] transition-colors ${
          isActive ? 'bg-pine-raised font-semibold text-white' : 'font-medium text-white/70 hover:bg-white/5 hover:text-white'
        }`
      }
    >
      {({ isActive }) => (
        <>
          {isActive && <span className="absolute inset-y-1.5 left-0 w-[3px] rounded-r bg-[#7CC3D6]" />}
          <Icon size={17} />
          {label}
        </>
      )}
    </NavLink>
  );
}

function Sidebar({ onNavigate }) {
  const { user, signOut, isAdmin } = useAuth();
  const navigate = useNavigate();
  return (
    <aside className="flex h-full w-60 flex-col bg-pine">
      <Link to="/" onClick={onNavigate} className="block border-b border-white/10 px-5 py-5 leading-tight">
        <span className="block font-display text-[21px] font-semibold text-white">Sanitary Station</span>
        <span className="mt-0.5 block text-[12.5px] text-white/60">City Health Office, San Carlos</span>
      </Link>
      <nav className="flex-1 overflow-y-auto px-3 py-4" aria-label="Main">
        {NAV.map((item) => <NavItem key={item.to} {...item} onNavigate={onNavigate} />)}
        {isAdmin && (
          <>
            <p className="mb-1 mt-5 px-3 text-[11.5px] font-semibold uppercase tracking-wider text-white/45">Administration</p>
            {ADMIN_NAV.map((item) => <NavItem key={item.to} {...item} onNavigate={onNavigate} />)}
          </>
        )}
      </nav>
      <div className="border-t border-white/10 p-4">
        <p className="truncate text-[14px] font-medium text-white">{user?.name}</p>
        <p className="mb-2 text-[12.5px] text-white/60">{user?.role === 'admin' ? 'Administrator' : 'Staff'}</p>
        <Link to="/account/password" onClick={onNavigate} className="mb-2 flex items-center gap-2 rounded-md px-1 py-1 text-[13px] text-white/70 transition-colors hover:text-white"><KeyRound size={14} /> Change password</Link>
        <button
          type="button"
          onClick={async () => {
            await signOut();
            navigate('/login');
          }}
          className="flex w-full items-center justify-center gap-2 rounded-md border border-white/25 px-3 py-2 text-[13.5px] font-semibold text-white/90 transition-colors hover:border-white/40 hover:bg-white/10 hover:text-white"
        >
          <LogOut size={15} /> Sign out
        </button>
      </div>
    </aside>
  );
}

export default function Shell({ children }) {
  const [open, setOpen] = useState(false);
  return (
    <div className="flex h-screen bg-bg">
      <div className="hidden lg:block">
        <Sidebar />
      </div>
      {open && (
        <div className="fixed inset-0 z-50 flex lg:hidden">
          <Sidebar onNavigate={() => setOpen(false)} />
          <button className="flex-1 bg-pine/60" onClick={() => setOpen(false)} aria-label="Close menu" />
        </div>
      )}
      <div className="flex min-w-0 flex-1 flex-col">
        <div className="flex h-12 shrink-0 items-center gap-3 bg-pine px-4 lg:hidden">
          <button type="button" onClick={() => setOpen(true)} aria-label="Open menu" className="rounded-md border border-white/25 p-1.5 text-white">
            {open ? <X size={18} /> : <Menu size={18} />}
          </button>
          <span className="font-display text-[17px] font-semibold text-white">Sanitary Station</span>
        </div>
        <main className="flex-1 overflow-y-auto px-4 py-7 sm:px-8">
          <div className="mx-auto w-full max-w-[1280px]">{children}</div>
        </main>
      </div>
    </div>
  );
}
