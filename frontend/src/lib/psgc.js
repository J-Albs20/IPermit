// Barangay options from the PSGC API (https://psgc.gitlab.io/api). If it cannot be reached the form falls back to typing.
const CITY_CODE = import.meta.env.VITE_PSGC_CITY_CODE || "064524000";
const cache = {};

/** Barangay names of the configured city, sorted. Returns [] when the API is unreachable. */
export async function fetchBarangays() {
  if (cache.list) return cache.list;
  // The PSA re-coded Negros after the Negros Island Region was re-created, so a couple of codes are tried.
  const codes = [...new Set([CITY_CODE, "0604524000", "1804524000"])];
  for (const code of codes) {
    try {
      const res = await fetch(`https://psgc.gitlab.io/api/cities-municipalities/${code}/barangays/`);
      if (!res.ok) continue;
      const rows = await res.json();
      if (Array.isArray(rows) && rows.length) {
        cache.list = rows.map((r) => r.name).sort((a, b) => a.localeCompare(b, undefined, { numeric: true }));
        return cache.list;
      }
    } catch {
      /* try the next code */
    }
  }
  return [];
}
