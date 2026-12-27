import { useState } from 'react';
import { PlugZap } from 'lucide-react';
import api, { errorMessage } from '../lib/api';
import { Button, Card, Field, Input, PageHeader, Select, useToast } from '../components/ui';

const KINDS = [['juridicals', 'Businesses (Select juridical)'], ['individuals', 'People (Select individual)']];

/** What to try, from the stage that failed and the text of the error. */
function hints(r) {
  const err = `${r.error || ''} ${r.body || ''}`.toLowerCase();
  if (r.stage === 'settings') return ['In Render open Environment and set SCIMS_ENABLED to true and SCIMS_BASE_URL to the API address. Then use Save, rebuild, and deploy.'];
  if (r.stage === 'connection') {
    if (err.includes('resolve host')) return ['The server cannot find that website name. Check SCIMS_BASE_URL for a typo, and check that the name works from outside the office (a name that only works inside the office cannot be reached from Render).'];
    if (err.includes('timed out') || err.includes('timeout')) return ['The server could not get an answer in time. The site may block requests from cloud servers, or be private to the office. Ask the SCIMS administrator to allow it.'];
    if (err.includes('ssl') || err.includes('certificate')) return ['The site\'s security certificate is not trusted from outside. Ask the SCIMS administrator to fix it.'];
    return ['The server could not reach SCIMS. Check SCIMS_BASE_URL, and ask the SCIMS administrator whether the site accepts requests from the internet.'];
  }
  if (r.stage === 'response') {
    const by = { 401: 'The login was refused. Check SCIMS_AUTH_TYPE (bearer, header, query or basic) and SCIMS_API_KEY, with no quotation marks or spaces.', 403: 'SCIMS refuses this server or this key. Ask the SCIMS administrator to allow it.', 404: 'The address is wrong. Check SCIMS_BASE_URL (often a missing /api at the end) and the path setting for this lookup.', 422: 'SCIMS did not accept the search. Check SCIMS_SEARCH_PARAM and the extra query setting.', 500: 'SCIMS failed on its side. Check the extra query setting (the include= part) and the search parameter, then ask the administrator.' };
    return [by[r.status] || 'SCIMS answered with an error. Read the answer text below and ask the SCIMS administrator.'];
  }
  if (r.count === 0) return ['SCIMS answered, but the system found no list. If other words do find results, set SCIMS_LIST_KEY to the name of the list that is shown under "Names in the answer" below. If nothing matches this search, try another word.'];
  return [];
}

const Row = ({ k, v }) => (
  <div className="flex gap-3 border-t border-line py-1.5 text-[13.5px] first:border-t-0"><dt className="w-44 flex-none text-muted">{k}</dt><dd className="min-w-0 break-words text-ink">{v === '' || v === null || v === undefined ? <span className="text-muted">(empty)</span> : String(v)}</dd></div>
);

export default function AdminScims() {
  const toast = useToast();
  const [kind, setKind] = useState('juridicals');
  const [q, setQ] = useState('');
  const [busy, setBusy] = useState(false);
  const [r, setR] = useState(null);

  const run = async (e) => {
    e.preventDefault();
    if (q.trim().length < 2) { toast('Type at least two letters to search for.', 'error'); return; }
    setBusy(true); setR(null);
    try { setR((await api.get('/admin/scims/test', { params: { kind, q: q.trim() } })).data); }
    catch (x) { setR({ ok: false, stage: 'server', error: errorMessage(x), config: null }); }
    finally { setBusy(false); }
  };

  const tone = !r ? '' : !r.ok ? 'border-red/40 bg-red-bg text-red' : r.count === 0 ? 'border-yellow/40 bg-yellow-bg text-yellow' : 'border-green/40 bg-green-bg text-green';
  const title = !r ? '' : !r.ok ? ({ settings: 'Not set up', connection: 'Could not connect', response: `SCIMS refused or failed (status ${r.status})`, server: 'The system itself did not answer' }[r.stage] || 'Failed')
    : r.count === 0 ? 'Connected, but nothing was read' : `Connected: ${r.count} record${r.count > 1 ? 's' : ''} found in ${r.ms} ms`;

  return (
    <>
      <PageHeader title="SCIMS connection test" subtitle="Tries one real search and shows where it stops working. Nothing is saved, and the key is never shown." />
      <Card className="mb-5">
        <form onSubmit={run} className="grid items-end gap-3 sm:grid-cols-[220px_1fr_auto]">
          <Field label="Search in"><Select value={kind} onChange={(e) => setKind(e.target.value)}>{KINDS.map(([k, v]) => <option key={k} value={k}>{v}</option>)}</Select></Field>
          <Field label="Search for" hint="A business or a person that exists in SCIMS"><Input value={q} onChange={(e) => setQ(e.target.value)} placeholder="Two or more letters" /></Field>
          <div className="pb-[22px] sm:pb-6"><Button type="submit" icon={PlugZap} loading={busy}>Test</Button></div>
        </form>
      </Card>

      {r && (
        <div className="space-y-5">
          <div className={`rounded-lg border px-4 py-3 ${tone}`}>
            <p className="text-[15px] font-semibold">{title}</p>
            {(r.error || r.note) && <p className="mt-1 text-[13.5px] text-ink">{r.error || r.note}</p>}
            {r.body && <pre className="mt-2 max-h-40 overflow-auto whitespace-pre-wrap rounded bg-white/70 p-2 text-[12.5px] text-ink">{r.body}</pre>}
          </div>

          {hints(r).length > 0 && <Card title="What to try">{hints(r).map((h) => <p key={h} className="text-[14px]">{h}</p>)}<p className="mt-2 text-[12.5px] text-muted">Settings are changed in Render, on the service's Environment page. After a change, use Save, rebuild, and deploy.</p></Card>}

          {r.ok && r.count > 0 && (
            <Card title="What the system read from the first record">
              <dl>{Object.entries(r.first || {}).map(([k, v]) => <Row key={k} k={k.replace(/_/g, ' ')} v={typeof v === 'object' && v !== null ? JSON.stringify(v) : v} />)}</dl>
              {r.employees_in_first !== null && r.employees_in_first !== undefined && <p className="mt-2 text-[13px] text-muted">Employees found in this record: {r.employees_in_first}</p>}
              <p className="mt-3 text-[12.5px] text-muted">If an important field above is empty, SCIMS uses another name for it. Send the list below to the developer, who writes the SCIMS_MAP setting.</p>
            </Card>)}
          {r.ok && (r.raw_keys || r.answer_keys) && <Card title={r.count === 0 ? 'Names in the answer' : 'Names SCIMS uses in the first record'}><p className="break-words text-[13.5px]">{(r.raw_keys || r.answer_keys).join(', ') || '(none)'}</p></Card>}

          {r.config && (
            <Card title="Settings the server is using">
              <dl>
                <Row k="Switched on" v={r.config.enabled ? 'yes' : 'no'} />
                <Row k="Base address" v={r.config.base_url} />
                <Row k="Path" v={r.config.path} />
                <Row k="Login method" v={`${r.config.auth_type}${r.config.auth_name ? ` (${r.config.auth_name})` : ''}`} />
                <Row k="Key or password set" v={r.config.key_set || r.config.login_set ? 'yes' : 'NO'} />
                <Row k="Search parameter" v={r.config.search_param} />
                <Row k="Extra query" v={r.config.query} />
                <Row k="List key" v={r.config.list_key} />
                <Row k="Wait at most" v={`${r.config.timeout} seconds`} />
              </dl>
            </Card>)}
        </div>)}
    </>
  );
}
