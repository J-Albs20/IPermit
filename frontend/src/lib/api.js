import axios from "axios";

// Base URL of the Laravel app (no trailing /api, it is added below)
// Empty (VITE_API_URL=) means the same address the website is served from, as in the deployed image.
export const BASE_URL = import.meta.env.VITE_API_URL ?? "http://localhost:8000";

const api = axios.create({
  baseURL: `${BASE_URL}/api`,
  withCredentials: true, // Laravel session cookie
  withXSRFToken: true, // attach the CSRF token on cross-origin requests
  headers: { Accept: "application/json" },
});

// Sanctum SPA login needs this once so Laravel can set the XSRF-TOKEN cookie.
export async function getCsrfCookie() {
  await axios.get(`${BASE_URL}/sanctum/csrf-cookie`, { withCredentials: true });
}

/** A readable message from a failed request (Laravel validation errors included). */
export function errorMessage(err, fallback = "Something went wrong. Please try again.") {
  const data = err?.response?.data;
  if (data?.errors) return Object.values(data.errors).flat().join(" ");
  return data?.message || (err?.response ? fallback : "Unable to reach the server.");
}

/** Field errors as { field: "message" } for showing under inputs. */
export function fieldErrors(err) {
  const out = {};
  Object.entries(err?.response?.data?.errors || {}).forEach(([k, v]) => (out[k] = v[0]));
  return out;
}

export default api;
