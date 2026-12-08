import { STANDARD_COLOR } from '../lib/format';

// The sanitation standard from the inspection form, drawn as one ruler from 0 to 100:
// below 50 Unsatisfactory, 50-69 Satisfactory, 70-89 Very Satisfactory, 90-100 Excellent.
const BANDS = [
  { label: 'Unsatisfactory', from: 0, to: 50 },
  { label: 'Satisfactory', from: 50, to: 70 },
  { label: 'Very Satisfactory', from: 70, to: 90 },
  { label: 'Excellent', from: 90, to: 100 },
];

/**
 * rating: a number puts a marker on the ruler (it moves as demerits are added).
 * counts: { [standard label]: n } shows how many inspections fall in each band (dashboard).
 */
export default function StandardScale({ rating = null, counts = null }) {
  const total = counts ? Object.values(counts).reduce((a, b) => a + b, 0) : 0;
  return (
    <div>
      {counts && (
        <div className="relative mb-1 h-9">
          {BANDS.map((b) => (
            <div key={b.label} className="absolute top-0 text-center" style={{ left: `${b.from}%`, width: `${b.to - b.from}%` }}>
              <span className="font-display text-[20px] font-semibold leading-none" style={{ color: counts[b.label] ? STANDARD_COLOR[b.label] : '#9AA9B2' }}>{counts[b.label] || 0}</span>
              {total > 0 && counts[b.label] > 0 && <span className="ml-1 text-[11.5px] text-muted">{Math.round((counts[b.label] / total) * 100)}%</span>}
            </div>
          ))}
        </div>
      )}
      <div className="relative">
        <div className="flex h-3.5 overflow-hidden rounded-sm" role="img" aria-label={rating != null ? `Rating ${rating} percent` : 'Sanitation standard scale'}>
          {BANDS.map((b) => (
            <div key={b.label} style={{ width: `${b.to - b.from}%`, backgroundColor: STANDARD_COLOR[b.label], opacity: rating != null && !counts && !(rating >= b.from && (rating < b.to || b.to === 100)) ? 0.32 : 1 }} className="border-r-2 border-white last:border-r-0" title={`${b.label}: ${b.from}${b.to === 100 ? '–100' : `–${b.to - 1}`}%`} />
          ))}
        </div>
        {rating != null && (
          <div className="pointer-events-none absolute -top-1.5 transition-[left] duration-300 motion-reduce:transition-none" style={{ left: `${Math.min(100, Math.max(0, rating))}%` }}>
            <div className="-ml-[1.5px] h-[26px] w-[3px] rounded-sm bg-ink" />
          </div>
        )}
      </div>
      <div className="relative mt-1 h-4 text-[11.5px] text-muted">
        {[0, 50, 70, 90, 100].map((n) => (
          <span key={n} className="absolute" style={{ left: `${n}%`, transform: n === 0 ? 'none' : n === 100 ? 'translateX(-100%)' : 'translateX(-50%)' }}>{n}</span>
        ))}
      </div>
      <div className="mt-1 flex flex-wrap gap-x-4 gap-y-0.5 text-[12.5px] text-muted">
        {BANDS.map((b) => (
          <span key={b.label} className="flex items-center gap-1.5"><span className="h-2.5 w-2.5 rounded-sm" style={{ backgroundColor: STANDARD_COLOR[b.label] }} />{b.label}</span>
        ))}
      </div>
    </div>
  );
}

/** A small ruler for table rows: the rating's place in the standard, with the number beside it. */
export function ScaleMini({ rating, standard, compact = false }) {
  if (rating == null) return <span className="text-muted">Not rated</span>;
  return (
    <span className="inline-flex items-center gap-2 whitespace-nowrap" title={`${rating}% ${standard}`}>
      <span className="relative inline-flex h-2.5 w-16 shrink-0 overflow-hidden rounded-sm">
        {BANDS.map((b) => <span key={b.label} className="border-r border-white last:border-0" style={{ width: `${b.to - b.from}%`, backgroundColor: STANDARD_COLOR[b.label] }} />)}
        <span className="absolute inset-y-0 w-[3px] bg-ink ring-1 ring-white" style={{ left: `calc(${rating}% - 1.5px)` }} />
      </span>
      <span className="text-[13px] font-semibold" style={{ color: STANDARD_COLOR[standard] }}>{rating}%</span>
      {!compact && <span className="text-[13px] text-ink">{standard}</span>}
    </span>
  );
}
