import api, { errorMessage } from './api';
import { HEALTH_CARD_PAGE, healthCardsPages, inspectionFormPage, inspectionLogPage, openPrintWindow, permitPage, printInto, sanitaryOrderPage, logbookPages } from './print';

/** Each action opens the print window straight away (click context), loads data, then prints. */
async function run(toast, title, build, opts) {
  const w = openPrintWindow();
  if (!w) return toast('Allow pop-ups for this site to print.', 'error');
  try {
    const html = await build();
    if (!html) {
      w.close();
      return toast('Nothing to print.', 'error');
    }
    printInto(w, title, html, opts);
  } catch (err) {
    w.close();
    toast(errorMessage(err), 'error');
  }
}

/** Sanitary permit of each establishment (its newest, or the chosen year's). */
export const printPermits = (toast, meta, establishmentIds, year) =>
  run(toast, 'Sanitary Permits', async () => {
    const { data } = await api.post('/print/permits', { establishment_ids: establishmentIds, year: year || undefined });
    return data.data.map((p) => permitPage(p, meta.office)).join('');
  });

/** Health cards: pass establishment ids (all their employees) or employee ids. Cards are created if needed. */
/** side: 'front' (default) | 'back' | 'both' (front then back of each, for a duplex printer). */
export const printHealthCards = (toast, meta, { establishmentIds, employeeIds, cardIds, side = 'front' }) =>
  run(toast, 'Health Cards', async () => {
    const { data } = await api.post('/print/health-cards', { establishment_ids: establishmentIds, employee_ids: employeeIds, card_ids: cardIds });
    if (!data.data.length) throw { response: { data: { message: 'There are no health certificates to print.' } } };
    return healthCardsPages(data.data, meta.office, side);
  }, { page: HEALTH_CARD_PAGE });

export const printInspectionForm = (toast, meta, inspection) => run(toast, 'Sanitary Inspection', async () => inspectionFormPage(inspection, meta));

export const printOrder = (toast, meta, order) => run(toast, 'Sanitary Order', async () => sanitaryOrderPage(order, meta.office));

export const printInspectionLog = (toast, meta, params, rangeLabel) =>
  run(
    toast,
    'Inspection Report',
    async () => {
      const { data } = await api.get('/inspections', { params: { ...params, per_page: 'all' } });
      return inspectionLogPage(data.data, meta.office, rangeLabel);
    },
    { landscape: true }
  );

export const printLogbook = (toast, meta, rows, periodLabel) =>
  run(toast, 'Logbook', async () => logbookPages(rows, meta.office, periodLabel), { landscape: true });

/** Exact permits, e.g. the ones listed in the logbook. */
export const printPermitsByIds = (toast, meta, permitIds) =>
  run(toast, 'Sanitary Permits', async () => {
    const { data } = await api.post('/print/permits', { permit_ids: permitIds });
    return data.data.map((p) => permitPage(p, meta.office)).join('');
  });

/** One exact permit (e.g. an older year from the permit history). */
export const printPermitById = (toast, meta, permitId) =>
  run(toast, 'Sanitary Permit', async () => {
    const { data } = await api.post('/print/permits', { permit_ids: [permitId] });
    return data.data.map((p) => permitPage(p, meta.office)).join('');
  });
