export const CLASSIFICATION_LABEL = { food: "Food", non_food: "Non-food" };

/** 2026-11-24 -> Nov 24, 2026 (dates from the API are plain YYYY-MM-DD, so no timezone shifting). */
export function fmtDate(value) {
  if (!value) return "—";
  const [y, m, d] = String(value).slice(0, 10).split("-").map(Number);
  if (!y) return "—";
  return new Date(y, m - 1, d).toLocaleDateString("en-PH", { year: "numeric", month: "short", day: "numeric" });
}

export function fmtLongDate(value) {
  if (!value) return "";
  const [y, m, d] = String(value).slice(0, 10).split("-").map(Number);
  return new Date(y, m - 1, d).toLocaleDateString("en-US", { year: "numeric", month: "long", day: "numeric" });
}

export const today = () => new Date().toLocaleDateString("en-CA"); // YYYY-MM-DD in local time

export const money = (n) => (n == null || n === "" ? "—" : Number(n).toLocaleString("en-PH", { style: "currency", currency: "PHP" }));

export const MONTHS = ["Jan", "Feb", "Mar", "Apr", "May", "Jun", "Jul", "Aug", "Sep", "Oct", "Nov", "Dec"];

export function ordinal(n) {
  const s = ["th", "st", "nd", "rd"];
  const v = n % 100;
  return n + (s[(v - 20) % 10] || s[v] || s[0]);
}

export const STATUS_STYLE = {
  Active: "bg-green-bg text-green",
  Expiring: "bg-yellow-bg text-yellow",
  Expired: "bg-red-bg text-red",
};

export const STANDARD_COLOR = {
  Excellent: "#2F7D4F",
  "Very Satisfactory": "#0B6E8A",
  Satisfactory: "#D08A12",
  Unsatisfactory: "#C4402F",
};
