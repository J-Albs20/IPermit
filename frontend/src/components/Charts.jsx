// Small charts drawn with plain SVG/HTML (no chart library).
export function Legend({ items }) {
  return (
    <div className="flex flex-wrap gap-x-4 gap-y-1">
      {items.map((it) => (
        <span key={it.label} className="flex items-center gap-1.5 text-[12.5px] text-muted">
          <span className="h-2.5 w-2.5 rounded-sm" style={{ backgroundColor: it.color }} />
          {it.label}
        </span>
      ))}
    </div>
  );
}

function niceMax(v) {
  const raw = Math.max(v, 4);
  const mag = 10 ** Math.floor(Math.log10(raw / 4));
  const step = [1, 2, 5, 10].map((m) => m * mag).find((s) => s * 4 >= raw);
  return step * 4;
}

/** Stacked bars per month. data: [{label, a, b}] series: [{key,label,color}] */
export function StackedBars({ data, series, height = 220, ariaLabel }) {
  const W = 640, pad = { t: 10, r: 8, b: 24, l: 30 };
  const iw = W - pad.l - pad.r, ih = height - pad.t - pad.b;
  const max = niceMax(Math.max(0, ...data.map((d) => series.reduce((s, x) => s + (d[x.key] || 0), 0))));
  const y = (v) => pad.t + ih - (v / max) * ih;
  const band = iw / data.length;
  const bw = Math.min(30, band * 0.6);
  // Show only the labels that fit: every 2nd, 3rd ... one when there are many bars (the hover text still names every bar).
  const labelWidth = Math.max(...data.map((d) => String(d.label).length)) * 6.4 + 12;
  const step = Math.max(1, Math.ceil(labelWidth / band));
  return (
    <svg viewBox={`0 0 ${W} ${height}`} className="w-full" role="img" aria-label={ariaLabel}>
      {[0, 1, 2, 3, 4].map((i) => (
        <g key={i}>
          <line x1={pad.l} x2={W - pad.r} y1={y((max / 4) * i)} y2={y((max / 4) * i)} stroke="#E3E9ED" />
          <text x={pad.l - 6} y={y((max / 4) * i) + 3.5} textAnchor="end" fontSize="10" fill="#5B6B72">{(max / 4) * i}</text>
        </g>
      ))}
      {data.map((d, i) => {
        let acc = 0;
        const cx = pad.l + band * i + band / 2;
        return (
          <g key={d.label}>
            {series.map((s) => {
              const v = d[s.key] || 0;
              const top = y(acc + v), h = y(acc) - top;
              acc += v;
              return v ? (
                <rect key={s.key} x={cx - bw / 2} y={top} width={bw} height={h} fill={s.color}>
                  <title>{`${d.label} ${s.label}: ${v}`}</title>
                </rect>
              ) : null;
            })}
            {i % step === 0 && <text x={cx} y={height - 8} textAnchor="middle" fontSize="10.5" fill="#5B6B72">{d.label}</text>}
          </g>
        );
      })}
    </svg>
  );
}

/** Horizontal bars. rows: [{label, value, color?}] */
export function HBars({ rows, color = '#0B6E8A', suffix = '' }) {
  const max = Math.max(1, ...rows.map((r) => r.value));
  if (!rows.length) return <p className="py-6 text-center text-[13px] text-muted">No data yet.</p>;
  return (
    <ul className="space-y-2">
      {rows.map((r) => (
        <li key={r.label} className="grid grid-cols-[110px_1fr_auto] items-center gap-3 text-[13px]">
          <span className="truncate text-ink" title={r.label}>{r.label}</span>
          <span className="h-3 rounded-sm bg-bg">
            <span className="block h-3 rounded-sm" style={{ width: `${(r.value / max) * 100}%`, backgroundColor: r.color || color }} />
          </span>
          <span className="w-10 text-right font-semibold text-ink">{r.value}{suffix}</span>
        </li>
      ))}
    </ul>
  );
}

/** One proportional bar with its legend (replaces a pie): parts [{label, value, color}] */
export function SplitBar({ parts, height = 14 }) {
  const total = parts.reduce((s, p) => s + p.value, 0);
  return (
    <div>
      <div className="flex overflow-hidden rounded-sm bg-bg" style={{ height }} role="img" aria-label={parts.map((p) => `${p.label} ${p.value}`).join(', ')}>
        {total > 0 && parts.filter((p) => p.value > 0).map((p) => (
          <div key={p.label} className="border-r-2 border-white last:border-r-0" style={{ width: `${(p.value / total) * 100}%`, backgroundColor: p.color }} title={`${p.label}: ${p.value}`} />
        ))}
      </div>
      <div className="mt-2 flex flex-wrap gap-x-5 gap-y-1">
        {parts.map((p) => (
          <span key={p.label} className="flex items-center gap-1.5 text-[13.5px]">
            <span className="h-2.5 w-2.5 rounded-sm" style={{ backgroundColor: p.color }} />
            <span className="text-muted">{p.label}</span>
            <b className="font-display text-[16px]">{p.value}</b>
          </span>
        ))}
      </div>
    </div>
  );
}