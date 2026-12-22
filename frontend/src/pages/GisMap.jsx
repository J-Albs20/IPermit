import { useEffect, useMemo, useRef, useState } from 'react';
import { Link } from 'react-router-dom';
import L from 'leaflet';
import { CircleMarker, GeoJSON, LayerGroup, LayersControl, MapContainer, Popup, TileLayer, useMap, useMapEvents } from 'react-leaflet';
import api, { errorMessage } from '../lib/api';
import { useMeta } from '../context/MetaContext';
import { Card, ClassBadge, PageHeader, Select, StatusBadge, useToast } from '../components/ui';
import { Moon } from 'lucide-react';
import { SAN_CARLOS } from '../components/LocationPicker';
import { fmtDate } from '../lib/format';

const COLORS = { Active: '#1C7C4A', Expiring: '#A85F00', Expired: '#B42318' };

// Base maps. The choice is remembered on this device.
const BASES = ['Map', 'Satellite'];
const BASE_KEY = 'ipermit.gis.base';
// Barangay border colours that stay readable on each base map.
const BORDER = { Map: '#0f5c3a', Satellite: '#ffffff' };
const NIGHT = '#6d28d9'; // ring colour of night-shift establishments
const norm = (v) => String(v || '').trim().toLowerCase();

/** Remembers which base map the person picked in the layer control. */
function BaseMemory({ onChange }) {
  useMapEvents({ baselayerchange: (e) => onChange(e.name) });
  return null;
}

/** A map layer under the pins for the barangay shapes, so a click on a pin is never taken by the shape behind it. */
function BarangayPane() {
  const map = useMap();
  useMemo(() => {
    if (!map.getPane('barangays')) map.createPane('barangays').style.zIndex = 350;
  }, [map]);
  return null;
}

/** Zooms to the chosen barangay, or back to the whole city when none is chosen. */
function FitBarangay({ geo, name }) {
  const map = useMap();
  useEffect(() => {
    const feature = name && geo?.features.find((f) => norm(f.properties.adm4_en) === norm(name));
    if (feature) map.fitBounds(L.geoJSON(feature).getBounds(), { padding: [24, 24] });
    else map.setView(SAN_CARLOS, 13);
  }, [geo, name, map]);
  return null;
}

export default function GisMap() {
  const { meta } = useMeta();
  const toast = useToast();
  const [f, setF] = useState({ classification: '', status: '', barangay: '', year: '', night_shift: '' });
  const [rows, setRows] = useState([]);
  const [loading, setLoading] = useState(true); // pins load in the background: the map itself shows at once
  const [total, setTotal] = useState(0);
  const [geo, setGeo] = useState(null); // barangay borders of the city
  const [base, setBase] = useState(() => { try { const b = localStorage.getItem(BASE_KEY); return BASES.includes(b) ? b : 'Map'; } catch { return 'Map'; } });
  const pickBase = (b) => { setBase(b); try { localStorage.setItem(BASE_KEY, b); } catch { /* private mode: not remembered */ } };

  useEffect(() => {
    fetch('/san-carlos-barangays.geojson').then((r) => (r.ok ? r.json() : null)).then(setGeo).catch(() => setGeo(null));
  }, []);

  useEffect(() => {
    const params = Object.fromEntries(Object.entries(f).filter(([, v]) => v));
    let stale = false; // ignore an answer that a newer filter has already replaced
    setLoading(true);
    Promise.all([
      api.get('/establishments', { params: { ...params, has_location: 1, per_page: 'all' } }),
      api.get('/establishments', { params: { ...params, per_page: 5 } }),
    ]).then(([a, b]) => { if (!stale) { setRows(a.data.data); setTotal(b.data.total); } })
      .catch((e) => { if (!stale) toast(errorMessage(e), 'error'); })
      .finally(() => { if (!stale) setLoading(false); });
    return () => { stale = true; };
  }, [f, toast]);

  const nightCount = useMemo(() => (rows || []).filter((e) => e.night_shift).length, [rows]);
  const counts = useMemo(() => (rows || []).reduce((c, e) => ({ ...c, [e.permit?.status]: (c[e.permit?.status] || 0) + 1 }), {}), [rows]);
  const set = (k) => (e) => setF((x) => ({ ...x, [k]: e.target.value }));
  const perBarangay = useMemo(() => (rows || []).reduce((c, e) => ({ ...c, [norm(e.barangay)]: (c[norm(e.barangay)] || 0) + 1 }), {}), [rows]);

  // A barangay shows its border only when it is highlighted: while the pointer is on it, or when it is chosen in the filter.
  const hiddenStyle = (b) => ({ color: BORDER[b], weight: 2, opacity: 0, fillColor: BORDER[b], fillOpacity: 0 }); // invisible, still catches the pointer
  const highlightStyle = (b) => ({ color: BORDER[b], weight: 4, opacity: 1, dashArray: null, fillColor: BORDER[b], fillOpacity: 0.14 });
  const latest = useRef({});
  latest.current = { base, barangay: f.barangay, options: meta?.barangays || [] };
  const isChosen = (feature) => latest.current.barangay && norm(feature.properties.adm4_en) === norm(latest.current.barangay);
  const styleOf = (feature) => (isChosen(feature) ? highlightStyle(latest.current.base) : hiddenStyle(latest.current.base));

  const eachBarangay = (feature, layer) => {
    const name = feature.properties.adm4_en;
    // a function, so the count is read when the tooltip opens and follows the filters
    layer.bindTooltip(() => `<b>${name}</b><br>${countsRef.current[norm(name)] || 0} pinned`, { sticky: true });
    layer.on({
      mouseover: (ev) => ev.target.setStyle(highlightStyle(latest.current.base)),
      mouseout: (ev) => ev.target.setStyle(styleOf(feature)),
      // a click chooses the barangay in the filter (and a second click clears it)
      click: () => {
        const match = latest.current.options.find((b) => norm(b) === norm(name));
        if (match) setF((x) => ({ ...x, barangay: norm(x.barangay) === norm(match) ? '' : match }));
      },
    });
  };
  const countsRef = useRef({});
  countsRef.current = perBarangay;
  const geoRef = useRef(null);
  // restyle in place, so the borders keep their on/off state in the layer control
  useEffect(() => { geoRef.current?.setStyle(styleOf); }, [base, f.barangay, geo]); // eslint-disable-line react-hooks/exhaustive-deps

  return (
    <>
      <PageHeader title="Map" subtitle="Pinned establishments, colored by the status of their sanitary permit." />
      <Card className="mb-4"><div className="grid gap-2 sm:grid-cols-2 lg:grid-cols-5">
        <Select value={f.classification} onChange={set('classification')} aria-label="Type"><option value="">Food and non-food</option><option value="food">Food</option><option value="non_food">Non-food</option></Select>
        <Select value={f.status} onChange={set('status')} aria-label="Status"><option value="">Any status</option><option>Active</option><option>Expiring</option><option>Expired</option></Select>
        <Select value={f.barangay} onChange={set('barangay')} aria-label="Barangay"><option value="">All barangays</option>{meta?.barangays.map((b) => <option key={b}>{b}</option>)}</Select>
        <Select value={f.night_shift} onChange={set('night_shift')} aria-label="Operating hours"><option value="">Day and night shift</option><option value="yes">Night shift only</option><option value="no">No night shift</option></Select>
        <Select value={f.year} onChange={set('year')} aria-label="Year"><option value="">Latest permit</option>{meta?.years.map((y) => <option key={y} value={y}>{y}</option>)}</Select>
      </div></Card>
      <Card bodyClass="p-0">
        <div className="relative h-[560px]">
          {loading && <div className="absolute left-3 top-3 z-[1000] rounded-full bg-card px-3 py-1 text-[12.5px] font-medium shadow-lg">Loading pins…</div>}
          {(
            <MapContainer center={SAN_CARLOS} zoom={13} style={{ height: '100%', width: '100%' }}>
              <BarangayPane />
              <BaseMemory onChange={pickBase} />
              <FitBarangay geo={geo} name={f.barangay} />
              <LayersControl position="topright">
                <LayersControl.BaseLayer name="Map" checked={base === 'Map'}>
                  <TileLayer attribution="&copy; OpenStreetMap contributors" url="https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png" />
                </LayersControl.BaseLayer>
                <LayersControl.BaseLayer name="Satellite" checked={base === 'Satellite'}>
                  <LayerGroup>
                    <TileLayer maxZoom={19} attribution="Tiles &copy; Esri &mdash; Source: Esri, Maxar, Earthstar Geographics and the GIS User Community"
                      url="https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}" />
                    <TileLayer maxZoom={19} attribution="&copy; Esri" url="https://server.arcgisonline.com/ArcGIS/rest/services/Reference/World_Boundaries_and_Places/MapServer/tile/{z}/{y}/{x}" />
                  </LayerGroup>
                </LayersControl.BaseLayer>
                {geo && (
                  <LayersControl.Overlay name="Highlight barangay border" checked>
                    <GeoJSON ref={geoRef} pane="barangays" data={geo} style={styleOf} onEachFeature={eachBarangay}
                      attribution="Barangay boundaries: PSA / PSGC data via faeldon/philippines-json-maps (MIT)" />
                  </LayersControl.Overlay>
                )}
              </LayersControl>
              {[...rows].sort((a, b) => Number(!!a.night_shift) - Number(!!b.night_shift)).map((e) => (
                <CircleMarker key={e.id} center={[e.latitude, e.longitude]} radius={(e.classification === 'food' ? 9 : 7) + (e.night_shift ? 2 : 0)}
                  pathOptions={{ color: e.night_shift ? NIGHT : '#fff', weight: e.night_shift ? 4 : 2, fillColor: COLORS[e.permit?.status] || '#5B6B72', fillOpacity: 0.95 }}>
                  <Popup minWidth={230}>
                    <div className="min-w-[200px] text-[13px]">
                      {e.photo_url && <a href={e.photo_url} target="_blank" rel="noreferrer"><img src={e.photo_url} alt={e.business_name} loading="lazy" className="mb-2 h-28 w-full rounded-md object-cover" /></a>}
                      <p className="font-bold">{e.business_name}</p>
                      <p className="mb-1 text-muted">{e.full_address}</p>
                      <div className="mb-1 flex flex-wrap gap-1.5"><ClassBadge value={e.classification} /><StatusBadge status={e.permit?.status} />{e.night_shift && <span className="inline-flex items-center gap-1 rounded-full bg-violet-100 px-2 py-0.5 text-[11.5px] font-semibold text-violet-800"><Moon size={11} />Night shift</span>}</div>
                      <p>{e.permit?.permit_no}, until {fmtDate(e.permit?.expires_at)}</p>
                      <Link to={`/permits/${e.id}`} className="font-semibold text-brand underline">Open</Link>
                    </div>
                  </Popup>
                </CircleMarker>))}
            </MapContainer>)}
          <div className="absolute bottom-3 left-3 z-[400] rounded-md border border-line bg-card/95 px-3 py-2 text-[12.5px] shadow">
            {Object.entries(COLORS).map(([s, c]) => <div key={s} className="flex items-center gap-2"><span className="h-3 w-3 rounded-full" style={{ background: c }} />{s} <b>{counts[s] || 0}</b></div>)}
            <div className="mt-1 flex items-center gap-2"><span className="h-3 w-3 rounded-full border-[3px] bg-card" style={{ borderColor: NIGHT }} />Night shift <b>{nightCount}</b></div>
            <p className="mt-1 text-muted">Large dot = food, small = non-food</p>
          </div>
        </div>
        {!loading && <p className="border-t border-line px-4 py-2.5 text-[13px] text-muted">{rows.length} of {total} establishments are pinned{total > rows.length ? `. ${total - rows.length} still need a map pin (open the establishment and choose Edit).` : '.'}</p>}
      </Card>
    </>
  );
}
