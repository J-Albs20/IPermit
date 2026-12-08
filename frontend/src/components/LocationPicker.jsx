import { MapContainer, TileLayer, CircleMarker, useMapEvents } from 'react-leaflet';
import { Button } from './ui';
import { MapPin } from 'lucide-react';

export const SAN_CARLOS = [10.4936, 123.4175];

function Clicker({ onPick }) {
  useMapEvents({ click: (e) => onPick(Number(e.latlng.lat.toFixed(7)), Number(e.latlng.lng.toFixed(7))) });
  return null;
}

/** Click the map to drop the pin. Used on the permit form and when editing an establishment. */
export default function LocationPicker({ latitude, longitude, onChange, height = 220 }) {
  const has = latitude != null && latitude !== '' && longitude != null && longitude !== '';
  const center = has ? [Number(latitude), Number(longitude)] : SAN_CARLOS;
  return (
    <div>
      <div className="overflow-hidden rounded-md border border-line" style={{ height }}>
        <MapContainer key={has ? 'pin' : 'none'} center={center} zoom={has ? 16 : 13} style={{ height: '100%', width: '100%' }}>
          <TileLayer attribution="&copy; OpenStreetMap contributors" url="https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png" />
          <Clicker onPick={onChange} />
          {has && <CircleMarker center={center} radius={9} pathOptions={{ color: '#fff', weight: 3, fillColor: '#B42318', fillOpacity: 1 }} />}
        </MapContainer>
      </div>
      <div className="mt-1.5 flex items-center justify-between text-[12px] text-muted">
        <span className="flex items-center gap-1"><MapPin size={13} /> {has ? `${Number(latitude).toFixed(5)}, ${Number(longitude).toFixed(5)}` : 'Click the map to pin the location (optional).'}</span>
        {has && <Button variant="ghost" size="sm" onClick={() => onChange(null, null)}>Remove pin</Button>}
      </div>
    </div>
  );
}
