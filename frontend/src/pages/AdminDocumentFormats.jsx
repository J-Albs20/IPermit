import { useEffect, useMemo, useRef, useState } from 'react';
import { RotateCcw } from 'lucide-react';
import api, { errorMessage } from '../lib/api';
import { useMeta } from '../context/MetaContext';
import { Button, Card, Confirm, Field, Input, PageHeader, Textarea, useToast } from '../components/ui';
import { DOC_DEFAULTS, DOC_EDITOR, DOC_TABS, OFFICE_FIELDS } from '../lib/documentFormats';
import { buildDocument, healthCardBackHtml, healthCardHtml, permitPage, withFormats } from '../lib/print';
import { PageSkeleton } from '../components/Skeletons';

const SAMPLE_PEOPLE = { inspector: { full_name: 'Juan Dela Cruz', position: 'Sanitary Inspector I' }, physician: { full_name: 'Maria Santos, M.D.', position: 'City Health Officer' } };
const SAMPLE_PERMIT = {
  permit_no: 'SP-2026-000001', issued_at: '2026-12-22', expires_at: '2026-12-31', or_no: '1234567', or_amount: '500.00', or_date: '2026-12-22', ...SAMPLE_PEOPLE,
  establishment: { business_name: 'Sample Food Store', nature_of_business: 'Carinderia', classification: 'food', full_address: 'Hacienda Rd., Barangay I, San Carlos City, Negros Occidental' },
};
const SAMPLE_CARD = {
  card: { hc_no: 'HC-2026-000001', issued_at: '2026-12-22', expires_at: '2026-12-31' },
  person: { full_name: 'Juan P. Reyes', occupation: 'Cook', age: 35, sex: 'Male', nationality: 'Filipino', photo: null },
  place_of_work: 'Sample Food Store', address: 'Hacienda Rd., Barangay I, San Carlos City', ...SAMPLE_PEOPLE,
};

/** The things in `draft` that differ from the built-in values: only these are saved. */
const changes = (draft, defaults) => Object.fromEntries(Object.entries(draft).filter(([k, v]) => v !== defaults[k]));

function Preview({ tab, draft, formats, office }) {
  const html = useMemo(() => {
    const merged = { ...formats, [tab]: changes(draft, tab === 'office' ? {} : DOC_DEFAULTS[tab]) };
    const offc = tab === 'office' ? { ...office, ...draft } : office;
    return withFormats(tab === 'office' ? formats : merged, () => {
      const box = (inner) => `<div style="display:flex;justify-content:center;gap:16px;flex-wrap:wrap;padding:10px;background:#eef1f3">${inner}</div>`;
      if (tab === 'permit') return buildDocument('Preview', permitPage(SAMPLE_PERMIT, offc));
      if (tab === 'health_card_front') return buildDocument('Preview', box(healthCardHtml(SAMPLE_CARD, offc)));
      if (tab === 'health_card_back') return buildDocument('Preview', box(healthCardBackHtml()));
      return buildDocument('Preview', box(`<div style="width:340px;transform-origin:top left">${healthCardHtml(SAMPLE_CARD, offc)}</div>`) + permitPage(SAMPLE_PERMIT, offc));
    });
  }, [tab, draft, formats, office]);

  const isPermit = tab === 'permit' || tab === 'office';
  const w = isPermit ? 794 : 400;
  const h = isPermit ? 2200 : 540;
  // the preview shrinks to fit the width it is given (a phone is narrower than a permit)
  const box = useRef(null);
  const [avail, setAvail] = useState(0);
  useEffect(() => {
    const el = box.current;
    if (!el) return undefined;
    const measure = () => setAvail(el.clientWidth);
    measure();
    const ro = new ResizeObserver(measure);
    ro.observe(el);
    return () => ro.disconnect();
  }, []);
  const base = isPermit ? 0.5 : 1;
  const scale = avail ? Math.min(base, avail / w) : base;
  return (
    <div ref={box} className="overflow-hidden rounded-md border border-line bg-white" style={{ height: h * scale, maxHeight: '78vh', overflowY: 'auto' }}>
      <iframe title="Preview of the document" srcDoc={html} style={{ width: w, height: h, border: 0, transform: `scale(${scale})`, transformOrigin: '0 0' }} />
    </div>
  );
}

function FieldInput({ name, label, type, value, defaultValue, onChange }) {
  const changed = value !== defaultValue;
  const reset = changed && (
    <button type="button" onClick={() => onChange(defaultValue)} className="ml-2 inline-flex items-center gap-1 text-[12px] font-medium text-brand hover:underline"><RotateCcw size={11} />Built-in</button>
  );
  if (type === 'bool') {
    return (
      <label className="flex items-center gap-2 text-[14px]">
        <input type="checkbox" className="h-4 w-4 accent-brand" checked={!!value} onChange={(e) => onChange(e.target.checked)} />
        {label}{reset}
      </label>
    );
  }
  const multi = type === 'long' || String(defaultValue).includes('\n');
  return (
    <Field label={<>{label}{reset}</>}>
      {type === 'rows' ? <Input type="number" min={1} max={6} value={value} onChange={(e) => onChange(Math.min(6, Math.max(1, Number(e.target.value) || 1)))} />
        : multi ? <Textarea rows={type === 'long' ? 4 : 2} value={value} onChange={(e) => onChange(e.target.value)} aria-label={label} />
          : <Input value={value} onChange={(e) => onChange(e.target.value)} aria-label={label} />}
    </Field>
  );
}

export default function AdminDocumentFormats() {
  const { meta, reload } = useMeta();
  const toast = useToast();
  const [tab, setTab] = useState('permit');
  const [drafts, setDrafts] = useState({});
  const [busy, setBusy] = useState(false);
  const [confirmReset, setConfirmReset] = useState(false);

  if (!meta) return <PageSkeleton />;

  const formats = meta.document_formats || {};
  const defaults = tab === 'office' ? meta.office_defaults : DOC_DEFAULTS[tab];
  const saved = { ...defaults, ...(formats[tab] || {}) };
  const draft = drafts[tab] || saved;
  const dirty = Object.keys(saved).some((k) => saved[k] !== draft[k]);
  const hasCustom = Object.keys(formats[tab] || {}).length > 0;
  const setField = (k) => (v) => setDrafts((d) => ({ ...d, [tab]: { ...(d[tab] || saved), [k]: v } }));

  const save = async () => {
    setBusy(true);
    try {
      const diff = changes(draft, defaults);
      if (Object.keys(diff).length) await api.put(`/admin/document-formats/${tab}`, { settings: JSON.stringify(diff) });
      else await api.delete(`/admin/document-formats/${tab}`);
      await reload();
      setDrafts((d) => ({ ...d, [tab]: undefined }));
      toast('Saved. Every document printed from now on uses it.');
    } catch (e) { toast(errorMessage(e), 'error'); } finally { setBusy(false); }
  };

  const restore = async () => {
    setConfirmReset(false);
    try {
      await api.delete(`/admin/document-formats/${tab}`);
      await reload();
      setDrafts((d) => ({ ...d, [tab]: undefined }));
      toast('The built-in format is back.');
    } catch (e) { toast(errorMessage(e), 'error'); }
  };

  const groups = tab === 'office' ? [['Office header, printed on every document', OFFICE_FIELDS]] : DOC_EDITOR[tab];

  return (
    <>
      <PageHeader title="Document formats" subtitle="Change the wording and options of the printed documents. The preview updates as you type, and nothing changes in the printouts until you save."
        actions={<>
          <Button variant="secondary" icon={RotateCcw} disabled={!hasCustom} onClick={() => setConfirmReset(true)}>Restore built-in</Button>
          <Button loading={busy} disabled={!dirty} onClick={save}>Save changes</Button>
        </>} />

      <div role="tablist" aria-label="Document" className="mb-4 flex flex-wrap gap-1 border-b border-line">
        {DOC_TABS.map(([k, label]) => {
          const unsaved = drafts[k] && Object.keys(drafts[k]).some((f) => drafts[k][f] !== { ...(k === 'office' ? meta.office_defaults : DOC_DEFAULTS[k]), ...(formats[k] || {}) }[f]);
          return (
            <button key={k} type="button" role="tab" aria-selected={tab === k} onClick={() => setTab(k)}
              className={`-mb-px border-b-2 px-4 py-2.5 text-[14px] font-semibold transition-colors ${tab === k ? 'border-brand text-brand' : 'border-transparent text-muted hover:text-ink'}`}>
              {label}{unsaved && <span className="ml-1.5 inline-block h-2 w-2 rounded-full bg-yellow align-middle" title="Unsaved changes" />}
            </button>);
        })}
      </div>

      <div className="grid items-start gap-5 xl:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
        <div className="space-y-4">
          {groups.map(([heading, fields]) => (
            <Card key={heading} title={heading}>
              <div className="grid gap-3.5">
                {fields.map(([name, label, type]) => (
                  <FieldInput key={name} name={name} label={label} type={type} value={draft[name]} defaultValue={defaults[name]} onChange={setField(name)} />
                ))}
              </div>
            </Card>))}
        </div>
        <div className="xl:sticky xl:top-2">
          <p className="mb-2 text-[13px] font-semibold text-muted">Preview with sample data{dirty ? ' (unsaved)' : ''}</p>
          <Preview tab={tab} draft={draft} formats={formats} office={meta.office} />
          <p className="mt-2 text-[12.5px] text-muted">The layout, sizes and the logos stay as they are. Long text can push the page past its border, so check the preview and a test print after a big change.</p>
        </div>
      </div>

      {confirmReset && <Confirm title="Restore built-in format" confirmLabel="Restore" message="Remove all your changes to this document and go back to the built-in wording?" onClose={() => setConfirmReset(false)} onConfirm={restore} />}
    </>
  );
}
