import { useEffect, useMemo, useRef, useState } from 'react';
import { Link } from 'react-router-dom';
import L from 'leaflet';
import { GeoJSON, LayerGroup, LayersControl, MapContainer, Marker, Popup, TileLayer, useMap, useMapEvents } from 'react-leaflet';
import api, { errorMessage } from '../lib/api';
import { useMeta } from '../context/MetaContext';
import { Button, Card, ClassBadge, Input, PageHeader, Select, StatusBadge, useToast } from '../components/ui';
import { Moon, Move } from 'lucide-react';
import { SAN_CARLOS } from '../components/LocationPicker';
import { fmtDate } from '../lib/format';

const COLORS = { Active: '#1C7C4A', Expiring: '#A85F00', Expired: '#B42318' };

// Base maps. The choice is remembered on this device.
const BASES = ['Map', 'Satellite'];
const BASE_KEY = 'ipermit.gis.base';
// Barangay border colours that stay readable on each base map.
const BORDER = { Map: '#0f5c3a', Satellite: '#ffffff' };
const NIGHT = '#6d28d9'; // badge colour of night-shift establishments
const norm = (v) => String(v || '').trim().toLowerCase();

// Pin colours by type; the small dot on a pin shows the permit status.
const TYPE_COLORS = { food: '#E8590C', shop: '#1D4ED8' };
// Pin symbols: a fork for food, a shop front for non-food.
const SYMBOL = {
  food: '<path d="M12 9v5a2 2 0 0 0 4 0V9M14 9v14M22 23V9c-3 1-4 4-4 8h4"/>',
  shop: '<path d="M10 14h16l-2-5H12zM11 14v9h14v-9M16 23v-5h4v5"/>',
};
const iconCache = {};

function pinIcon(e) {
  const status = COLORS[e.permit?.status] || '#5B6B72';
  const type = e.classification === 'food' ? 'food' : 'shop';
  const color = TYPE_COLORS[type];
  const key = `${status}-${type}-${!!e.night_shift}`;
  iconCache[key] ||= L.divIcon({
    className: '',
    iconSize: [28, 36],
    iconAnchor: [14, 35],
    popupAnchor: [0, -33],
    html: `<svg width="28" height="36" viewBox="0 0 36 46" style="overflow:visible;filter:drop-shadow(0 3px 3px rgba(0,0,0,.35))">
      <path d="M18 45C18 45 2 28 2 17a16 16 0 0 1 32 0c0 11-16 28-16 28Z" fill="${color}" stroke="#fff" stroke-width="2.5"/>
      <g transform="translate(0 1)" fill="none" stroke="#fff" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">${SYMBOL[type]}</g>
      <circle cx="5" cy="6" r="6" fill="${status}" stroke="#fff" stroke-width="2"/>
      ${e.night_shift ? `<circle cx="31" cy="6" r="8" fill="${NIGHT}" stroke="#fff" stroke-width="2"/><path d="M33 9a4.5 4.5 0 0 1-5-6 4.5 4.5 0 1 0 5 6Z" fill="#fff"/>` : ''}
    </svg>`,
  });
  return iconCache[key];
}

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

  // Search
  const [query, setQuery] = useState('');
  const mapRef = useRef(null);
  const markers = useRef({});

  // Moving pins: nothing is saved until the person presses Save.
  const [moving, setMoving] = useState(false);
  const [pending, setPending] = useState(null); // { id, name, lat, lng }
  const [saving, setSaving] = useState(false);

  useEffect(() => {
    fetch('/san-carlos-barangays.geojson').then((r) => (r.ok ? r.json() : null)).then(setGeo).catch(() => setGeo(null));
  }, []);

  useEffect(() => {
    const params = Object.fromEntries(Object.entries(f).filter(([, v]) => v));
    let stale = false; // ignore an answer that a newer filter has already replaced
    setLoading(true);
    setPending(null);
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

  const q = norm(query);
  const matches = q
    ? rows.filter((e) => [e.business_name, e.owner_name, e.full_address, e.permit?.permit_no]
        .some((v) => norm(v).includes(q))).slice(0, 8)
    : [];

  // Fly to the chosen pin, then open its preview.
  const show = (e) => {
    const map = mapRef.current;
    if (!map) return;
    setQuery('');
    map.closePopup();
    map.once('moveend', () => markers.current[e.id]?.openPopup());
    map.flyTo([Number(e.latitude), Number(e.longitude)], 18, { duration: 1 });
  };

  const savePin = async () => {
    const { id, lat, lng } = pending;
    setSaving(true);
    try {
      await api.patch(`/establishments/${id}`, { latitude: lat, longitude: lng });
      setRows((list) => list.map((e) => (e.id === id ? { ...e, latitude: lat, longitude: lng } : e)));
      setPending(null);
      toast('Pin location saved.');
    } catch (x) {
      toast(errorMessage(x), 'error');
    } finally {
      setSaving(false);
    }
  };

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
      <PageHeader title="Map" subtitle="Pinned establishments, colored by food and non-food. The dot shows permit status." />
      <Card className="mb-4"><div className="grid gap-2 sm:grid-cols-2 lg:grid-cols-5">
        <Select value={f.classification} onChange={set('classification')} aria-label="Type"><option value="">Food and non-food</option><option value="food">Food</option><option value="non_food">Non-food</option></Select>
        <Select value={f.status} onChange={set('status')} aria-label="Status"><option value="">Any status</option><option>Active</option><option>Expiring</option><option>Expired</option></Select>
        <Select value={f.barangay} onChange={set('barangay')} aria-label="Barangay"><option value="">All barangays</option>{meta?.barangays.map((b) => <option key={b}>{b}</option>)}</Select>
        <Select value={f.night_shift} onChange={set('night_shift')} aria-label="Operating hours"><option value="">Day and night shift</option><option value="yes">Night shift only</option><option value="no">No night shift</option></Select>
        <Select value={f.year} onChange={set('year')} aria-label="Year"><option value="">Latest permit</option>{meta?.years.map((y) => <option key={y} value={y}>{y}</option>)}</Select>
      </div></Card>
      <Card className="mb-4">
        <div className="flex flex-col gap-2 sm:flex-row">
          <Input type="search" value={query} onChange={(ev) => setQuery(ev.target.value)}
            onKeyDown={(ev) => { if (ev.key === 'Enter' && matches[0]) show(matches[0]); }}
            placeholder="Search a pin by business name, owner, address or permit number" aria-label="Search a pin" />
          <Button variant={moving ? 'primary' : 'secondary'} onClick={() => { setMoving((m) => !m); setPending(null); }}>
            <Move size={15} /> {moving ? 'Done' : 'Move pins'}
          </Button>
        </div>
        {q && (
          <ul className="mt-2 max-h-64 overflow-y-auto rounded-md border border-line">
            {matches.map((e) => (
              <li key={e.id}>
                <button type="button" onClick={() => show(e)} className="block w-full px-3 py-2 text-left hover:bg-brand-light">
                  <span className="block text-[14px] font-semibold">{e.business_name}</span>
                  <span className="block text-[12.5px] text-muted">{e.full_address}</span>
                </button>
              </li>
            ))}
            {!matches.length && <li className="px-3 py-2 text-[13px] text-muted">{loading ? 'Loading pins…' : 'No pinned establishment matches.'}</li>}
          </ul>
        )}
        {moving && (
          <div className="mt-2 flex flex-wrap items-center gap-2 rounded-md bg-brand-light px-3 py-2 text-[13px] text-brand-dark">
            <span className="mr-auto">{pending ? `New spot for ${pending.name}. Save it?` : 'Drag a pin to its correct spot.'}</span>
            {pending && <Button variant="secondary" size="sm" onClick={() => setPending(null)} disabled={saving}>Cancel</Button>}
            {pending && <Button size="sm" loading={saving} onClick={savePin}>Save</Button>}
          </div>
        )}
      </Card>
      <Card bodyClass="p-0">
        <div className="relative h-[560px]">
          {loading && <div className="absolute left-3 top-3 z-[1000] rounded-full bg-card px-3 py-1 text-[12.5px] font-medium shadow-lg">Loading pins…</div>}
          <MapContainer ref={mapRef} center={SAN_CARLOS} zoom={13} style={{ height: '100%', width: '100%' }}>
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
            {rows.map((e) => (
              <Marker key={e.id} ref={(m) => { markers.current[e.id] = m; }}
                position={pending?.id === e.id ? [pending.lat, pending.lng] : [e.latitude, e.longitude]}
                icon={pinIcon(e)} title={e.business_name} zIndexOffset={e.night_shift ? 500 : 0}
                draggable={moving && !saving && (!pending || pending.id === e.id)}
                eventHandlers={{
                  dragend: (ev) => {
                    const p = ev.target.getLatLng();
                    setPending({ id: e.id, name: e.business_name, lat: Number(p.lat.toFixed(7)), lng: Number(p.lng.toFixed(7)) });
                  },
                }}>
                <Popup minWidth={230}>
                  <Link to={`/permits/${e.id}`} className="block min-w-[200px] cursor-pointer text-[13px]" style={{ color: 'inherit', textDecoration: 'none' }}>
                    {(e.logo_url || e.photo_url) && <img src={(e.logo_url || e.photo_url)} alt={e.business_name} loading="lazy" className="mb-2 h-28 w-full rounded-md object-cover" />}
                    <span className="block font-bold">{e.business_name}</span>
                    <span className="mb-1 block text-muted">{e.full_address}</span>
                    <span className="mb-1 flex flex-wrap gap-1.5">
                      <ClassBadge value={e.classification} />
                      <StatusBadge status={e.permit?.status} />
                      {e.night_shift && <span className="inline-flex items-center gap-1 rounded-full bg-violet-100 px-2 py-0.5 text-[11.5px] font-semibold text-violet-800"><Moon size={11} />Night shift</span>}
                    </span>
                    <span className="block">{e.permit?.permit_no}, until {fmtDate(e.permit?.expires_at)}</span>
                  </Link>
                </Popup>
              </Marker>
            ))}
          </MapContainer>
          <div className="absolute bottom-3 left-3 z-[400] rounded-md border border-line bg-card/95 px-3 py-2 text-[12.5px] shadow">
            {[['Food', TYPE_COLORS.food, 'food'], ['Non-food', TYPE_COLORS.shop, 'non_food']].map(([label, c, value]) => (
              <div key={value} className="flex items-center gap-2"><span className="h-3 w-3 rounded-sm" style={{ background: c }} />{label} <b>{rows.filter((e) => e.classification === value).length}</b></div>
            ))}
            <p className="mt-1.5 text-muted">Dot = permit status</p>
            {Object.entries(COLORS).map(([s, c]) => <div key={s} className="flex items-center gap-2"><span className="h-3 w-3 rounded-full" style={{ background: c }} />{s} <b>{counts[s] || 0}</b></div>)}
            <div className="mt-1 flex items-center gap-2"><Moon size={12} style={{ color: NIGHT }} />Night shift <b>{nightCount}</b></div>
          </div>
        </div>
        {!loading && <p className="border-t border-line px-4 py-2.5 text-[13px] text-muted">{rows.length} of {total} establishments are pinned{total > rows.length ? `. ${total - rows.length} still need a map pin (open the establishment and choose Edit).` : '.'}</p>}
      </Card>
    </>
  );
}