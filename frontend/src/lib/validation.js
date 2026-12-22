/** Small helpers for the form error traps. */
export const isBlank = (v) => v == null || String(v).trim() === '';

/** Scrolls to the first field that shows an error (fields with an error carry data-invalid). */
export function scrollToFirstError() {
  setTimeout(() => document.querySelector('[data-invalid]')?.scrollIntoView({ behavior: 'smooth', block: 'center' }), 50);
}
