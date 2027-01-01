import { DOC_DEFAULTS } from './documentFormats';
import { fmtDate, fmtLongDate, money, ordinal } from './format';

/* Printing: documents are built as HTML and shown in a new window, then the browser's print dialog opens.
   Batch printing simply puts many documents in the same window, one per page (cards: several per page). */

export const esc = (v) =>
  String(v ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);
const nl = (v) => esc(v).replace(/\n/g, '<br>');

// The administrator's changes to the wording (meta.document_formats), set once the meta is loaded. Built-in wording: lib/documentFormats.js.
let FORMATS = {};
export const setDocumentFormats = (formats) => { FORMATS = formats || {}; };
/** Builds something with other formats for a moment (the editor's unsaved preview), then puts the real ones back. */
export function withFormats(formats, build) {
  const before = FORMATS;
  FORMATS = formats || {};
  try { return build(); } finally { FORMATS = before; }
}
/** The wording and options of one document: the built-in ones with the administrator's changes on top. */
const F = (key) => ({ ...DOC_DEFAULTS[key], ...(FORMATS[key] || {}) });

/** Prepare a hidden frame inside the current page (no new tab or window); fill it later with printInto(). */
export function openPrintWindow() {
  const frame = document.createElement('iframe');
  frame.setAttribute('aria-hidden', 'true');
  frame.style.cssText = 'position:fixed;left:-10000px;top:0;width:210mm;height:297mm;border:0;opacity:0;pointer-events:none';
  document.body.appendChild(frame);
  return { frame, close: () => frame.remove() };
}

/** The complete HTML of a printable document (also used for the on-screen certificate preview). */
export function buildDocument(title, body, { landscape = false, page } = {}) {
  // `page` replaces the default A4 @page rule, e.g. the health certificates use short bond with no margin.
  const pageRule = page || `size: A4 ${landscape ? 'landscape' : 'portrait'}; margin: 12mm;`;
  return `<!doctype html><html><head><meta charset="utf-8"><title>${esc(title)}</title><style>${CSS}
  @page { ${pageRule} }</style></head><body>${body}</body></html>`;
}

/** Write the document into the hidden frame and open the browser's print dialog over the current page. */
export function printInto(w, title, body, opts = {}) {
  const { frame } = w;
  const doc = frame.contentDocument;
  doc.open();
  doc.write(buildDocument(title, body, opts));
  doc.close();
  const cleanup = () => setTimeout(() => w.close(), 500);
  const go = () => {
    const win = frame.contentWindow;
    win.addEventListener('afterprint', cleanup, { once: true });
    win.focus();
    win.print();
    setTimeout(w.close, 120000); // fallback if the browser never fires afterprint
  };
  // wait for logos/seals to load so they are not missing from the print
  const pending = [...doc.images].filter((img) => !img.complete);
  if (!pending.length) return setTimeout(go, 100);
  let left = pending.length;
  const done = () => { if (--left === 0) go(); };
  pending.forEach((img) => { img.addEventListener('load', done, { once: true }); img.addEventListener('error', done, { once: true }); });
  setTimeout(() => { if (left > 0) { left = -1; go(); } }, 3000);
}

const CSS = `
*{box-sizing:border-box} body{font-family:Arial,Helvetica,sans-serif;color:#111;font-size:12px;margin:0}
.page{page-break-after:always;padding:4mm} .page:last-child{page-break-after:auto}
.hdr{text-align:center;line-height:1.35;position:relative} .hdr b{font-size:13px} .hdr .office{font-size:15px;font-weight:700;letter-spacing:.5px}
.logo{position:absolute;right:0;top:0;width:70px;height:70px;object-fit:contain;border:1px solid #999}
h1.t{text-align:center;font-size:20px;letter-spacing:2px;margin:14px 0 4px} h2.t{text-align:center;font-size:14px;margin:10px 0}
table{border-collapse:collapse;width:100%} th,td{border:1px solid #222;padding:4px 6px;vertical-align:top;font-size:11.5px} th{background:#eee;text-align:center}
.nb td,.nb th{border:none;padding:2px 4px}
.sig{display:flex;justify-content:space-around;margin-top:48px;text-align:center} .sig div{min-width:210px} .sig .ln{border-top:1px solid #111;margin-top:34px;padding-top:3px;font-weight:700}
.small{font-size:10.5px;color:#444} .c{text-align:center} .r{text-align:right} .big{font-size:15px}

*{-webkit-print-color-adjust:exact;print-color-adjust:exact}
/* ---- Sanitary permit (the green-paper form) ---- */
.pm{page-break-after:always;padding:0} .pm:last-child{page-break-after:auto}
.pm-outer{border:3px solid #111;padding:5px;height:262mm;overflow:hidden} .pm-inner{border:1.5px solid #111;height:100%;padding:7mm 11mm 5mm;display:flex;flex-direction:column;font-family:Arial,Helvetica,sans-serif}
.pm-head{display:grid;grid-template-columns:30mm 1fr 34mm;align-items:center;font-family:"Times New Roman",Times,serif;font-weight:700;font-size:14.5pt;line-height:1.28;text-align:center}
.pm-head img{width:24mm;height:24mm;object-fit:contain} .pm-head .slot{width:28mm;height:28mm}
.pm-title{font-family:"Times New Roman",Times,serif;font-weight:700;font-size:46pt;letter-spacing:-0.5px;text-align:center;color:#8a6a35;margin:4mm 0 4mm;line-height:1}
.pm-lbl{font-size:11pt;margin:0 0 2mm} .pm-val{font-family:"Times New Roman",Times,serif;font-weight:700;text-align:center;text-decoration:underline;line-height:1.25}
.pm-cap{font-size:9.5pt;text-align:center;margin:0.5mm 0 4mm}
.pm-row{font-size:11pt;margin:0 0 2.6mm} .pm-row b{font-family:"Times New Roman",Times,serif;font-size:12pt} 
.pm-row .u{display:inline-block;min-width:55mm;border-bottom:1px solid #111;font-family:"Times New Roman",Times,serif;font-weight:700;font-size:12pt;padding:0 2mm}
.pm-row.al{display:grid;grid-template-columns:52mm auto;justify-content:start;align-items:baseline}
.pm-row.al .u{width:50mm;min-width:0}
.pm-law{font-size:11pt;text-align:justify;text-indent:16mm;margin:2mm 0 4mm;line-height:1.4}
.pm-sign{display:grid;grid-template-columns:1fr 1fr;column-gap:10mm;font-size:11pt;margin-top:1mm}
.pm-sign .n{font-family:"Times New Roman",Times,serif;font-weight:700;font-size:12.5pt;text-decoration:underline;margin-top:9mm} .pm-sign .p{font-size:10.5pt}
.pm-paid{margin-top:3mm;font-size:11pt;line-height:1.65;display:grid;grid-template-columns:26mm 40mm;justify-content:start;column-gap:3mm;align-items:baseline}
.pm-paid .k{text-align:left}
.pm-paid .v{min-height:5mm;padding:0 2mm;font-family:"Times New Roman",Times,serif;font-weight:700}
.pm-banner{margin-top:auto;background:#6b4a2b;color:#fff;font-weight:700;font-size:17pt;line-height:1.2;text-align:center;padding:2.5mm 4mm;text-transform:uppercase}
.pm-foot{font-family:"Times New Roman",Times,serif;font-weight:700;font-style:italic;font-size:24pt;text-align:center;margin-top:3mm}

/* ---- Health certificate (EHS Form No. 102-A) ----
   The printed page IS a quarter of a short bond sheet (4.25 x 5.5 in, no margin), so the print preview shows the whole
   certificate and it comes out on 1/4 of the paper. One certificate per page. Nothing has a fill: the paper colour shows through. */
.hc-sheet{display:flex;justify-content:center;padding:8mm}
.hc-cell{display:block}
.hc-fit{width:100.8mm;height:132.16mm;flex:none} .hc-fit .hc{transform:scale(1.12);transform-origin:0 0}
@media print{
.hc-sheet{display:block;padding:0;width:107.95mm;height:139mm;overflow:hidden;page-break-after:always} .hc-sheet:last-child{page-break-after:auto}
.hc-cell{display:flex;width:107.95mm;height:139mm;align-items:center;justify-content:center}
}
.hc{width:90mm;height:118mm;border:1px solid #c9d3cd;border-radius:3mm;overflow:hidden;background:transparent;display:flex;flex-direction:column;break-inside:avoid;font-family:Arial,Helvetica,sans-serif;color:#10231a}
.hc-head {background:transparent; border-bottom: 1px solid #000000;color:#000000;height:17mm;flex:none;display:grid;grid-template-columns:13mm 1fr 13mm;align-items:center;column-gap:2mm;padding:0 3.5mm;text-align:center;line-height:1.2}
.hc-head .rp{font-size:5.4pt;letter-spacing:.6px;font-weight:700} .hc-head .cty{font-size:10.5pt;font-weight:800} .hc-head .fac{font-size:6.6pt}
.hc-head .circ{width:12mm;height:12mm;border-radius:50%;color:#444;display:flex;align-items:center;justify-content:center;font-size:4.4pt;font-weight:700;text-align:center;overflow:hidden;position:relative} .hc-head .circ img{position:absolute;inset:0;width:100%;height:100%;object-fit:contain;background:transparent}
.hc-body{flex:1;min-height:0;padding:2mm 4mm 1.5mm;display:flex;flex-direction:column;position:relative}
.hc-form{position:absolute;right:4mm;top:1.5mm;font-size:4.8pt;color:#8a958e}
.hc-top{display:grid;grid-template-columns:19mm 1fr;column-gap:3mm;margin-top:1.5mm}
.hc-photo{width:19mm;height:19mm;border:1px dashed #6b7d72;border-radius:2mm;overflow:hidden;display:flex;align-items:center;justify-content:center;text-align:center;font-size:5pt;color:#6b7d72;line-height:1.3}
.hc-photo.has{border:1px solid #6b7d72} .hc-photo img{width:100%;height:100%;object-fit:cover;display:block}
.hc-title{font-size:12.5pt;font-weight:800;line-height:1.08;margin:0}
.hc-reg{margin-top:2mm;background:transparent;border:1px solid #8c9a92;border-radius:1.2mm;padding:1.2mm 2mm;font-size:6.6pt;font-weight:700} .hc-reg span{font-size:8pt;margin-left:1.5mm}
.hc-law{margin:1.6mm 0 1mm;border-left:1.2mm solid #1d6b3b;padding:0.8mm 0 0.8mm 2mm;background:transparent;font-size:5.4pt;line-height:1.45;color:#3d4f45}
.hc-law i{display:inline-block;min-width:11mm;border-bottom:1px solid #6b7d72;font-style:normal}
.hc-f{margin-top:1.1mm} .hc-f .l{font-size:4.8pt;font-weight:700;letter-spacing:.7px;color:#1d6b3b;text-transform:uppercase}
.hc-f .v{border-bottom:1px solid #8c9a92;min-height:3.9mm;font-size:8.2pt;font-weight:700;padding-top:0.6mm;line-height:1.15}
.hc-f .v.sm{font-size:7pt;font-weight:600} .hc-3{display:grid;grid-template-columns:.7fr .8fr 1.5fr;column-gap:3mm}
.hc-sig{display:grid;grid-template-columns:1fr 1fr;column-gap:7mm;align-items:end;margin-top:auto;padding-top:1.5mm;font-size:5pt;text-align:center;color:#4a5a51}
.hc-sig .ln{border-top:1px solid #333;padding-top:0.6mm;min-height:6mm} .hc-sig b{display:block;font-size:6.2pt;color:#10231a}
.hcb{display:block;border:1px solid #444;padding:4mm 4.5mm 0}
.hcb-h{text-align:center;font-size:9.5pt;font-weight:800;letter-spacing:.4px}
.hcb-p{margin:1.4mm 0 0;font-size:6.2pt;line-height:1.42;text-align:justify}
.hcb-t{text-align:center;font-size:6.2pt;margin:3.4mm 0 0.7mm;letter-spacing:.2px}
table.hb{width:100%;border-collapse:collapse;table-layout:fixed;border:1.2px solid #222}
table.hb th{font-size:5.6pt;font-weight:700;border:1px solid #222;padding:0.7mm 0;height:4.4mm}
table.hb td{border:1px solid #222;height:4.8mm;padding:0}
.hc-boss{margin:1mm auto 0;width:62%;text-align:center;font-size:5pt;color:#4a5a51} .hc-boss .ln{border-top:1px solid #333;padding-top:0.6mm} .hc-boss b{display:block;font-size:6.2pt;color:#10231a}
.hc-foot{border-top:1px solid #000000;flex:none;background:transparent;color:#000000;display:grid;grid-template-columns:1fr 1fr;height:11mm}
.hc-foot>div{padding:1.8mm 3.5mm;border-right:1px solid rgba(0, 0, 0, 0.35)} .hc-foot>div:last-child{border:0}
.hc-foot .l{font-size:4.6pt;font-weight:700;letter-spacing:.7px} .hc-foot .v{font-size:8.5pt;font-weight:800;margin-top:0.8mm;padding:0; border-bottom:1px solid #000000;line-height:1.15}
@media print{.noprint{display:none}}
`;

const header = (office, logo) => `
<div class="hdr">
  ${logo ? `<img class="logo" src="${esc(logo)}" alt="">` : ''}
  ${esc(office.republic)}<br>${esc(office.province)}<br>${esc(office.city)}<br>
  <span class="office">${esc(office.name).toUpperCase()}</span>
</div>`;

/* ------------------------------ Sanitary permit (matches the City Health Office's green permit) ------------------------------ */

// The official seal and the Kalusugan logo: put seal.png and kalusugan.png in frontend/public/ and they print automatically.
const asset = (name) => `${window.location.origin}/${name}`;
const logoImg = (name) => `<img src="${esc(asset(name))}" alt="" onerror="this.style.visibility='hidden'">`;

const mdy = (v) => { const [y, m, d] = String(v).slice(0, 10).split('-'); return `${m}/${d}/${y}`; };

// Set to a color (for example '#8be15a') to print the green paper too. Leave empty to print on green paper stock.
const PERMIT_PAPER = '';

export function permitPage(p, office) {
  const e = p.establishment;
  const f = F('permit');
  const paper = PERMIT_PAPER ? `style="background:${PERMIT_PAPER}"` : '';
  return `<div class="pm" ${paper}><div class="pm-outer"><div class="pm-inner">
  <div class="pm-head">
    ${logoImg('seal.png')}
    <div>${esc(office.republic)}<br>${esc(office.province)}<br>${esc(office.city).toUpperCase()}<br><span style="font-size:17pt">${esc(office.facility).toUpperCase()}</span><br><span style="font-size:17pt">(${esc(office.name).toUpperCase()})</span></div>
    ${logoImg('kalusugan.png')}
  </div>
  <div class="pm-title">${nl(f.title)}</div>
  ${e.logo_url ? `<img class="pm-photo" src="${esc(e.logo_url)}" alt="" style="float:right;width:24mm;height:24mm;object-fit:cover;border:1px solid #555">` : ''}
  <p class="pm-lbl">${esc(f.issued_to)}</p>
  <div class="pm-val" style="font-size:15pt;margin-top:4mm">${esc(e.business_name).toUpperCase()}</div>
  <p class="pm-cap">${esc(f.registered_caption)}</p>
  <div class="pm-val" style="font-size:15pt;margin-top:3mm">${esc(e.nature_of_business || (e.classification === 'food' ? 'Food establishment' : 'Non-food establishment')).toUpperCase()}</div>
  <p class="pm-cap">${esc(f.nature_caption)}</p>
  <p class="pm-row" style="margin-top:2mm"><b>${esc(f.address_label)}</b> <b>${esc(e.full_address).toUpperCase()}</b></p>
  <p class="pm-row al" style="margin-top:4mm"><b>${esc(f.permit_no_label)}</b> <span class="u">${esc(p.permit_no)}</span></p>
  <p class="pm-row al"><b>${esc(f.issued_label)}</b> <b class="u">${esc(mdy(p.issued_at))}</b></p>
  <p class="pm-row al"><b>${esc(f.expires_label)}</b> <b class="u">${esc(mdy(p.expires_at))}</b></p>
  <p class="pm-law">${nl(f.law)}</p>
  <div class="pm-sign">
    <div>${esc(f.recommend_label)}
      <div class="n">${esc(p.inspector?.full_name || '').toUpperCase()}</div><div class="p">${esc(p.inspector?.position || '')}</div>
     ${f.show_payment ? `<div class="pm-paid">
      <span class="k">${esc(f.or_no_label)}</span><span class="v">${esc(p.or_no || '')}</span>
      <span class="k">${esc(f.or_amount_label)}</span><span class="v">${esc(p.or_amount ?? '')}</span>
      <span class="k">${esc(f.or_date_label)}</span><span class="v">${esc(p.or_date || '')}</span>
    </div>` : ''}
    </div>
    <div style="padding-left:6mm">${esc(f.approved_label)}
    <div class="n">${esc(p.physician?.full_name || '').toUpperCase()}</div><div class="p">${esc(p.physician?.position || '')}</div>
  </div>
  </div>
  ${f.banner ? `<div class="pm-banner">${nl(f.banner)}</div>` : ''}
  ${f.footer ? `<div class="pm-foot">${esc(f.footer)}</div>` : ''}
</div></div></div>`;
}

/* ------------------------------ Health certificate (EHS Form No. 102-A), a quarter of a short bond sheet ------------------------------ */

/** One certificate. `d` is a health-card document from the API: { card, person, place_of_work, address, inspector, physician }. */
export function healthCardHtml(d, office) {
  const p = d.person;
  const f = F('health_card_front');
  return `
  <div class="hc">
    <div class="hc-head">
      <div class="circ">${nl(f.seal_caption)}${logoImg('seal.png')}</div>
      <div><div class="rp">${esc(f.republic_line)}</div><div class="cty">${esc(office.city_short).toUpperCase()}</div><div class="fac">${esc(office.health_facility)}</div></div>
      <div class="circ">${nl(f.smoking_caption)}${logoImg('nofixers.png')}</div>
    </div>
    <div class="hc-body">
      ${f.show_form_no ? `<div class="hc-form">${esc(f.form_no)}</div>` : ''}
      <div class="hc-top">
        ${p.photo ? `<div class="hc-photo has"><img src="${esc(p.photo)}" alt=""></div>` : `<div class="hc-photo">${nl(f.photo_text)}</div>`}
        <div><p class="hc-title">${nl(f.title)}</p><div class="hc-reg">${esc(f.reg_label)}<span>${esc(d.card.hc_no)}</span></div></div>
      </div>
      <div class="hc-law">${nl(f.law).replace(/\{blank\}/g, '<i></i>')}</div>
      <div class="hc-f"><div class="l">${esc(f.name_label)}</div><div class="v">${esc(p.full_name)}</div></div>
      <div class="hc-f"><div class="l">${esc(f.occupation_label)}</div><div class="v">${esc(p.occupation || '')}</div></div>
      <div class="hc-3">
        <div class="hc-f"><div class="l">${esc(f.age_label)}</div><div class="v">${esc(p.age ?? '')}&nbsp;</div></div>
        <div class="hc-f"><div class="l">${esc(f.sex_label)}</div><div class="v">${esc(p.sex || '')}&nbsp;</div></div>
        <div class="hc-f"><div class="l">${esc(f.nationality_label)}</div><div class="v">${esc(p.nationality || '')}&nbsp;</div></div>
      </div>
      <div class="hc-f"><div class="l">${esc(f.work_label)}</div><div class="v sm">${esc(d.place_of_work || '')}&nbsp;</div><div class="v sm">${esc(d.address || '')}&nbsp;</div></div>
      <div class="hc-sig">
        <div><div class="ln">${esc(f.patient_sig)}</div></div>
        <div> <b>${esc(d.inspector?.full_name || '')}</b><div class="ln">${esc(f.inspector_label)}</div></div>
      </div>
      <div class="hc-boss"><b>${esc(d.physician?.full_name || '')}</b><div class="ln">${nl(f.head_label)}</div></div>
    </div>
    ${f.show_dates ? `<div class="hc-foot">
      <div><div class="l">${esc(f.issued_label)}</div><div class="v">${esc(fmtDate(d.card.issued_at))}</div></div>
      <div><div class="l">${esc(f.expires_label)}</div><div class="v">${esc(fmtDate(d.card.expires_at))}</div></div>
    </div>` : ''}
  </div>`;
}

/** Page rule for printing health certificates: the page is 1/4 of short bond (4.25 x 5.5 in), no margin. Pass it as `{ page: HEALTH_CARD_PAGE }`. */
export const HEALTH_CARD_PAGE = 'size: 4.25in 5.5in; margin: 0;';

/**
 * One side per page; each page is a quarter of a short bond sheet.
 * side: 'front' | 'back' | 'both' (front then back for every certificate, for a duplex printer).
 */
export function healthCardsPages(docs, office, side = 'front') {
  const page = (html) => `<div class="hc-sheet"><div class="hc-cell"><div class="hc-fit">${html}</div></div></div>`;
  return docs.map((d) => [side !== 'back' && page(healthCardHtml(d, office)), side !== 'front' && page(healthCardBackHtml(d))].filter(Boolean).join('')).join('');
}

/** The back of the certificate (the printed card has it): the notice and blank tables for the exam results. */
export function healthCardBackHtml() {
  const f = F('health_card_back');
  const rows = Math.min(6, Math.max(1, Number(f.rows) || 3));
  const table = (title) => `<div class="hcb-t">${esc(title)}</div>
    <table class="hb"><thead><tr><th>${esc(f.col_date)}</th><th>${esc(f.col_kind)}</th><th>${esc(f.col_result)}</th></tr></thead><tbody>${'<tr><td></td><td></td><td></td></tr>'.repeat(rows)}</tbody></table>`;
  return `
  <div class="hc hcb">
    <div class="hcb-h">${esc(f.title)}</div>
    <p class="hcb-p">${nl(f.notice)}</p>
    ${f.show_t1 ? table(f.t1) : ''}
    ${f.show_t2 ? table(f.t2) : ''}
    ${f.show_t3 ? table(f.t3) : ''}
  </div>`;
}

/** Front and back one under the other, for the on-screen preview. */
export const healthCardPreview = (d, office) => `<div style="display:flex;flex-direction:column;align-items:center;gap:8px;padding:4px 0">
  <div style="font:600 11px Arial;color:#5b6b62">FRONT</div>${healthCardHtml(d, office)}
  <div style="font:600 11px Arial;color:#5b6b62;margin-top:6px">BACK</div>${healthCardBackHtml(d)}
</div>`;

/* ------------------------------ Sanitary inspection form (food) ------------------------------ */

export function inspectionFormPage(i, meta) {
  const e = i.establishment;
  const failed = new Map((i.items || []).map((r) => [r.item_no, r]));
  const rows = Object.entries(meta.items).map(([no, label]) => {
    const r = failed.get(Number(no));
    return `<tr><td>${no}. ${esc(label)}</td><td class="c"><b>${r ? 'X' : ''}</b></td><td>${esc(r?.assessment || '')}</td><td>${esc(r?.corrective_measure || '')}</td></tr>`;
  }).join('');
  const people = [i.inspector, ...(i.aides || [])].filter(Boolean);
  return `<div class="page">
  ${header(meta.office, e.logo_url)}
  <h2 class="t">SANITARY INSPECTION OF FOOD AND ESTABLISHMENT</h2>
  <table class="nb" style="margin-bottom:6px">
    <tr><td><b>Establishment:</b> ${esc(e.business_name)}</td><td><b>Date issued:</b> ${esc(fmtDate(i.inspected_on))}</td></tr>
    <tr><td><b>Owner / Manager:</b> ${esc(e.owner_name || '')}</td><td><b>Sanitary Permit No.:</b> ${esc(e.latest_permit?.permit_no || '—')}</td></tr>
    <tr><td><b>Address:</b> ${esc(e.full_address)}</td><td><b>No. of Personnel:</b> ${i.personnel_count} &nbsp; <b>No. of Certificate:</b> ${i.certificate_count}</td></tr>
  </table>
  <table><thead><tr><th style="width:36%">ITEMS</th><th style="width:9%">DEMERIT (X)</th><th>ASSESSMENT</th><th>RECOMMENDED CORRECTIVE MEASURES</th></tr></thead><tbody>${rows}</tbody></table>
  <p><b>TOTAL DEMERITS:</b> ${i.demerit_total} &nbsp;&nbsp; <b>RATING:</b> ${i.rating ?? '—'}% &nbsp;&nbsp; <b>STANDARD:</b> ${esc(i.standard || '—')}</p>
  <p class="small">NOTE: Non-complying items are indicated with an (X). Every such item is weighted a demerit of ${meta.demerit_points}. The rating of the establishment is therefore 100 − (number of demerits × ${meta.demerit_points}) and is expressed as a percentage (%) rating.</p>
  <table style="width:55%"><tr><th colspan="2">SANITATION STANDARD</th></tr>
    <tr><td>Excellent</td><td class="c">90% – 100%</td></tr><tr><td>Very Satisfactory</td><td class="c">70% – 89%</td></tr><tr><td>Satisfactory</td><td class="c">50% – 69%</td></tr></table>
  ${i.violations ? `<p><b>Violation/s:</b> ${nl(i.violations)}</p>` : ''}
  <div class="sig" style="margin-top:34px">
    <div><span class="small">Received by:</span><div class="ln">&nbsp;</div>Owner / Operator / Manager<br><span class="small">Date: ${esc(fmtDate(i.inspected_on))}</span></div>
    <div><span class="small">Inspected by:</span><div class="ln">${esc(i.inspector?.full_name || '')}</div>Sanitation Inspector<br><span class="small">Date: ${esc(fmtDate(i.inspected_on))}</span>${people.length > 1 ? `<br><span class="small">With: ${esc(people.slice(1).map((p) => p.full_name).join(', '))}</span>` : ''}</div>
  </div>
</div>`;
}

/* ------------------------------ Sanitary order ------------------------------ */

export function sanitaryOrderPage(o, office) {
  const e = o.establishment;
  const dates = [o.inspected_on, o.reinspected_on].filter(Boolean).map(fmtLongDate).join(' and ');
  const people = (o.personnel || []).map((p) => `${esc(p.full_name)} – ${esc(p.position)}`).join('<br>');
  return `<div class="page">
  ${header(office, e.logo_url)}
  <h1 class="t" style="font-size:18px">SANITARY ORDER</h1>
  <p class="c small">${esc(ordinal(o.sequence))} Sanitary Order</p>
  <table class="nb" style="margin-bottom:8px">
    <tr><td style="width:62%"><b>Name of Owner:</b> ${esc(e.owner_name || '')}</td><td><b>Date:</b> ${esc(fmtLongDate(o.processed_on))}</td></tr>
    <tr><td colspan="2"><b>Name of Establishment:</b> ${esc(e.business_name)}</td></tr>
    <tr><td colspan="2"><b>Address:</b> ${esc(e.full_address)}</td></tr>
    <tr><td colspan="2"><b>Type of Establishment:</b> ${esc(e.nature_of_business || '')} (${e.classification === 'food' ? 'Food' : 'Non-food'})</td></tr>
  </table>
  <p>Sir/Madam:</p>
  <p style="text-align:justify">An inspection of your premise/establishment was made on <b>${esc(dates)}</b> and the following findings are noted. Kindly effect necessary measures to correct/comply with the recommendations in order to avoid steps that may cause your business to cease its operation.</p>
  <table><thead><tr><th style="width:50%">SANITARY VIOLATIONS NOTED</th><th>SANITARY ORDER FOR IMPLEMENTATION</th></tr></thead>
    <tbody><tr><td style="height:230px">${nl(o.violations_noted)}</td><td>${nl(o.order_text)}</td></tr></tbody></table>
  <table class="nb" style="margin-top:10px"><tr>
    <td style="width:50%"><b>Inspected by:</b><br>${people}</td>
    <td class="c"><b>Prepared by:</b><br><br><br><b>${esc(o.head_inspector?.full_name || '')}</b><br>${esc(o.head_inspector?.position || '')}</td></tr></table>
  <div class="sig" style="margin-top:24px"><div><span class="small">Noted and recommended for compliance:</span><div class="ln">${esc(o.physician?.full_name || '')}</div>${esc(o.physician?.position || '')}</div></div>
  <p class="small">cc: Mayor's Office · Legal Office · Barangay Captain, ${esc(e.barangay || '')} · ${esc(e.owner_name || 'Owner')} · CHO File</p>
</div>`;
}

/* ------------------------------ Inspection log (Food and Non-Food Establishment Inspection Report) ------------------------------ */

export function inspectionLogPage(rows, office, rangeLabel) {
  const body = rows.map((i) => {
    const e = i.establishment;
    const desc = esc(e.nature_of_business || '');
    const staff = [i.inspector, ...(i.aides || [])].filter(Boolean).map((p) => esc(p.full_name)).join(', ');
    return `<tr><td>${esc(fmtDate(i.inspected_on))}</td><td>${esc(e.owner_name || '')}</td><td>${esc(e.full_address)}</td><td>${esc(e.business_name)}</td>
      <td>${e.classification === 'food' ? desc : ''}</td><td>${e.classification === 'non_food' ? desc : ''}</td>
      <td class="c">${esc(e.latest_permit?.permit_no || 'None')}</td><td class="c">${i.certificate_count}</td>
      <td>${esc(i.violations || (i.items?.length ? i.items.map((x) => x.item_label).join('; ') : ''))}</td><td>${staff}</td></tr>`;
  }).join('');
  return `<div class="page">
  <div class="hdr"><b>${esc(office.name).toUpperCase()} — ${esc(office.city)}</b></div>
  <h2 class="t">FOOD AND NON-FOOD ESTABLISHMENT INSPECTION REPORT</h2>
  <p class="c small">${esc(rangeLabel)}</p>
  <table><thead><tr><th rowspan="2">DATE</th><th rowspan="2">NAME OF OWNER</th><th rowspan="2">ADDRESS</th><th rowspan="2">NAME OF ESTABLISHMENT</th>
    <th colspan="2">CLASSIFICATION / DESCRIPTION</th><th rowspan="2">SANITARY PERMIT NO.</th><th rowspan="2"># OF HEALTH CARDS</th><th rowspan="2">SANITARY VIOLATION/S</th><th rowspan="2">SANITATION INSPECTOR / AIDE</th></tr>
    <tr><th>FOOD</th><th>NON-FOOD</th></tr></thead><tbody>${body || '<tr><td colspan="10" class="c">No inspections in this range.</td></tr>'}</tbody></table>
</div>`;
}

/* ------------------------------ Logbook: one section per barangay ------------------------------ */

export function logbookPages(rows, office, periodLabel) {
  const groups = [...new Set(rows.map((r) => r.barangay))].sort();
  return groups.map((barangay) => {
    const list = rows.filter((r) => r.barangay === barangay);
    const permits = list.filter((r) => r.type === 'permit').length;
    const body = list.map((r, n) => `<tr><td class="c">${n + 1}</td><td>${esc(fmtDate(r.date))}</td><td>${esc(r.number)}</td>
      <td>${r.type === 'permit' ? 'Sanitary permit' : 'Health card'}</td><td>${esc(r.name)}</td><td>${esc(r.detail || '')}</td>
      <td>${esc(r.application_type)}</td><td>${esc(r.receipts.map((x) => x.number).join(', '))}</td><td>${esc(r.created_by_name || 'Not recorded')}</td></tr>`).join('');
    return `<div class="page">
  <div class="hdr">${esc(office.republic)}<br>${esc(office.city)}<br><span class="office">${esc(office.name).toUpperCase()}</span></div>
  <h2 class="t">LOGBOOK OF SANITARY PERMITS AND HEALTH CARDS</h2>
  <p class="c"><b>Barangay: ${esc(barangay)}</b><br>${esc(periodLabel)}</p>
  <table><thead><tr><th>#</th><th>Date</th><th>Document No.</th><th>Document</th><th>Establishment / Person</th><th>Owner / Occupation</th><th>Application</th><th>Receipt No.</th><th>Recorded by</th></tr></thead><tbody>${body}</tbody></table>
  <p class="small">Sanitary permits: ${permits} &nbsp; Health cards: ${list.length - permits} &nbsp; Total: ${list.length}</p>
</div>`;
  }).join('');
}
