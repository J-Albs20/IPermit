import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { Activity, FileCog, FolderCog, ScrollText, UserCog, Users } from 'lucide-react';
import api, { errorMessage } from '../lib/api';
import { Button, Card, PageHeader, Stat, useToast } from '../components/ui';
import { PageSkeleton } from '../components/Skeletons';

const Block = ({ title, to, linkLabel, children }) => (
  <Card title={title} actions={<Link to={to} className="text-[13.5px] font-semibold text-brand hover:underline">{linkLabel}</Link>}>
    <div className="grid grid-cols-2 gap-x-6 gap-y-5 lg:grid-cols-4">{children}</div>
  </Card>
);

const Tile = ({ to, icon: Icon, title, text }) => (
  <Link to={to} className="group flex items-start gap-3 rounded-lg border border-line bg-card p-4 transition-colors hover:border-brand hover:bg-brand-light">
    <span className="flex h-10 w-10 flex-none items-center justify-center rounded-md bg-brand-light text-brand group-hover:bg-card"><Icon size={20} /></span>
    <span>
      <span className="block text-[15px] font-semibold text-ink">{title}</span>
      <span className="block text-[13px] leading-snug text-muted">{text}</span>
    </span>
  </Link>
);

export default function AdminDashboard() {
  const toast = useToast();
  const [d, setD] = useState(null);

  useEffect(() => { api.get('/admin/overview').then((r) => setD(r.data)).catch((e) => toast(errorMessage(e), 'error')); }, [toast]);

  if (!d) return <PageSkeleton />;
  const { accounts: a, personnel: p, documents: doc } = d;

  const attention = [
    p.inspectors_without_account > 0 && { to: '/admin/accounts', text: `${p.inspectors_without_account} inspector${p.inspectors_without_account > 1 ? 's' : ''} in the personnel list cannot sign in to the mobile app yet (no account).` },
    a.disabled > 0 && { to: '/admin/accounts', text: `${a.disabled} disabled account${a.disabled > 1 ? 's' : ''}.` },
    doc.permits.expired > 0 && { to: '/admin/documents', text: `${doc.permits.expired} sanitary permit${doc.permits.expired > 1 ? 's' : ''} past the expiration date.` },
    doc.health_cards.expired > 0 && { to: '/admin/documents', text: `${doc.health_cards.expired} health certificate${doc.health_cards.expired > 1 ? 's' : ''} past the expiration date.` },
  ].filter(Boolean);

  return (
    <>
      <PageHeader title="Administration" subtitle="Accounts, personnel and every document of the office, in one place." />

      <div className="mb-6 grid gap-3 md:grid-cols-2 xl:grid-cols-3">
        <Tile to="/admin/accounts" icon={UserCog} title="Accounts" text="Add, edit, disable or remove office and inspector logins." />
        <Tile to="/admin/activity" icon={Activity} title="Account activity" text="Which account added which documents, and when." />
        <Tile to="/admin/audit" icon={ScrollText} title="Audit log" text="Who created, changed or deleted what, and who signed in. Deleted records keep their data here." />
        <Tile to="/personnel" icon={Users} title="Personnel" text="The inspectors, aides and physicians used in the forms." />
        <Tile to="/admin/formats" icon={FileCog} title="Document formats" text="Change the wording and options of the printed permit and health certificate." />
        <Tile to="/admin/documents" icon={FolderCog} title="Document records" text="Find, edit or delete permits, certificates, inspections and orders." />
      </div>

      <div className="space-y-5">
        <Card title="Needs attention">
          {attention.length === 0 ? <p className="text-[14px] text-muted">Nothing needs attention.</p> : (
            <ul>{attention.map((x) => (
              <li key={x.text} className="flex items-center justify-between gap-3 border-t border-line py-2 text-[14px] first:border-t-0">
                <span>{x.text}</span>
                <Link to={x.to}><Button variant="secondary" size="sm">Open</Button></Link>
              </li>))}</ul>)}
        </Card>

        <Block title="Accounts" to="/admin/accounts" linkLabel="Manage accounts">
          <Stat label="All accounts" value={a.total} sub={`${a.active} active, ${a.disabled} disabled`} />
          <Stat label="Administrators" value={a.by_role.admin} />
          <Stat label="Office staff" value={a.by_role.staff} />
          <Stat label="Inspectors (mobile)" value={a.by_role.inspector} />
        </Block>

        <Block title="Personnel" to="/personnel" linkLabel="Manage personnel">
          <Stat label="All personnel" value={p.total} />
          <Stat label="Sanitary inspectors" value={p.inspectors} sub={p.inspectors_without_account ? `${p.inspectors_without_account} without an account` : 'All have an account'} color={p.inspectors_without_account ? '#A85F00' : undefined} />
          <Stat label="Sanitation aides" value={p.aides} />
          <Stat label="Physicians" value={p.physicians} />
        </Block>

        <Block title="Documents" to="/admin/documents" linkLabel="Open document records">
          <Stat label="Sanitary permits" value={doc.permits.total} sub={`${doc.permits.expired} expired`} />
          <Stat label="Health certificates" value={doc.health_cards.total} sub={`${doc.health_cards.expired} expired`} />
          <Stat label="Inspections" value={doc.inspections.total} sub={`${doc.inspections.scheduled} scheduled, ${doc.inspections.done} done`} />
          <Stat label="Sanitary orders" value={doc.sanitary_orders.total} />
        </Block>
      </div>
    </>
  );
}
