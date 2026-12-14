import { useEffect, useMemo, useState } from 'react';
import { Link } from 'react-router-dom';
import { CircleMarker, MapContainer, Popup, TileLayer } from 'react-leaflet';
import api, { errorMessage } from '../lib/api';
import { useMeta } from '../context/MetaContext';
import { Card, ClassBadge, PageHeader, Select, StatusBadge, useToast } from '../components/ui';
import { SAN_CARLOS } from '../components/LocationPicker';
import { fmtDate } from '../lib/format';
import { MapSkeleton } from '../components/Skeletons';

const COLORS = { Active: '#1C7C4A', Expiring: '#A85F00', Expired: '#B42318' };

export default function GisMap() {
  const { meta } = useMeta();
  const toast = useToast();
  const [f, setF] = useState({ classification: '', status: '', barangay: '', year: '' });
  const [rows, setRows] = useState(null);
  const [total, setTotal] = useState(0);

  useEffect(() => {
    const params = Object.fromEntries(Object.entries(f).filter(([, v]) => v));
    setRows(null);
    Promise.all([
      api.get('/establishments', { params: { ...params, has_location: 1, per_page: 'all' } }),
      api.get('/establishments', { params: { ...params, per_page: 5 } }),
    ]).then(([a, b]) => { setRows(a.data.data); setTotal(b.data.total); }).catch((e) => toast(errorMessage(e), 'error'));
  }, [f, toast]);

  const counts = useMemo(() => (rows || []).reduce((c, e) => ({ ...c, [e.permit?.status]: (c[e.permit?.status] || 0) + 1 }), {}), [rows]);
  const set = (k) => (e) => setF((x) => ({ ...x, [k]: e.target.value }));

  return (
    <>
      <PageHeader title="Map" subtitle="Pinned establishments, colored by the status of their sanitary permit." />
      <Card className="mb-4"><div className="grid gap-2 sm:grid-cols-2 lg:grid-cols-4">
        <Select value={f.classification} onChange={set('classification')} aria-label="Type"><option value="">Food and non-food</option><option value="food">Food</option><option value="non_food">Non-food</option></Select>
        <Select value={f.status} onChange={set('status')} aria-label="Status"><option value="">Any status</option><option>Active</option><option>Expiring</option><option>Expired</option></Select>
        <Select value={f.barangay} onChange={set('barangay')} aria-label="Barangay"><option value="">All barangays</option>{meta?.barangays.map((b) => <option key={b}>{b}</option>)}</Select>
        <Select value={f.year} onChange={set('year')} aria-label="Year"><option value="">Latest permit</option>{meta?.years.map((y) => <option key={y} value={y}>{y}</option>)}</Select>
      </div></Card>
      <Card bodyClass="p-0">
        <div className="relative h-[560px]">
          {!rows ? <MapSkeleton /> : (
            <MapContainer center={SAN_CARLOS} zoom={13} style={{ height: '100%', width: '100%' }}>
              <TileLayer attribution="&copy; OpenStreetMap contributors" url="https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png" />
              {rows.map((e) => (
                <CircleMarker key={e.id} center={[e.latitude, e.longitude]} radius={e.classification === 'food' ? 9 : 7}
                  pathOptions={{ color: '#fff', weight: 2, fillColor: COLORS[e.permit?.status] || '#5B6B72', fillOpacity: 0.95 }}>
                  <Popup>
                    <div className="min-w-[190px] text-[13px]">
                      <p className="font-bold">{e.business_name}</p>
                      <p className="mb-1 text-muted">{e.full_address}</p>
                      <div className="mb-1 flex gap-1.5"><ClassBadge value={e.classification} /><StatusBadge status={e.permit?.status} /></div>
                      <p>{e.permit?.permit_no}, until {fmtDate(e.permit?.expires_at)}</p>
                      <Link to={`/permits/${e.id}`} className="font-semibold text-brand underline">Open</Link>
                    </div>
                  </Popup>
                </CircleMarker>))}
            </MapContainer>)}
          <div className="absolute bottom-3 left-3 z-[400] rounded-md border border-line bg-card/95 px-3 py-2 text-[12.5px] shadow">
            {Object.entries(COLORS).map(([s, c]) => <div key={s} className="flex items-center gap-2"><span className="h-3 w-3 rounded-full" style={{ background: c }} />{s} <b>{counts[s] || 0}</b></div>)}
            <p className="mt-1 text-muted">Large dot = food, small = non-food</p>
          </div>
        </div>
        {rows && <p className="border-t border-line px-4 py-2.5 text-[13px] text-muted">{rows.length} of {total} establishments are pinned{total > rows.length ? `. ${total - rows.length} still need a map pin (open the establishment and choose Edit).` : '.'}</p>}
      </Card>
    </>
  );
}
