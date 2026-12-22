import { useCallback, useEffect, useRef, useState } from 'react';
import { Camera, Trash2, Upload } from 'lucide-react';
import { Button, Modal } from './ui';

const SIZE = 480; // the saved photo is a 480 x 480 JPEG (1x1)

/** Centre-crops any image or video frame to a square and returns it as a small JPEG data URL. */
function toSquareJpeg(source, width, height) {
  const side = Math.min(width, height);
  const canvas = document.createElement('canvas');
  canvas.width = SIZE;
  canvas.height = SIZE;
  const ctx = canvas.getContext('2d');
  ctx.fillStyle = '#fff';
  ctx.fillRect(0, 0, SIZE, SIZE);
  ctx.drawImage(source, (width - side) / 2, (height - side) / 2, side, side, 0, 0, SIZE, SIZE);
  return canvas.toDataURL('image/jpeg', 0.85);
}

function fileToSquareJpeg(file) {
  return new Promise((resolve, reject) => {
    const url = URL.createObjectURL(file);
    const img = new Image();
    img.onload = () => { try { resolve(toSquareJpeg(img, img.naturalWidth, img.naturalHeight)); } catch (e) { reject(e); } finally { URL.revokeObjectURL(url); } };
    img.onerror = () => { URL.revokeObjectURL(url); reject(new Error('That file is not a picture.')); };
    img.src = url;
  });
}

/** Live camera. Calls onCapture(dataUrl) with the shot; onClose() closes it. */
function CameraModal({ onCapture, onClose, onUseDeviceCamera }) {
  const videoRef = useRef(null);
  const streamRef = useRef(null);
  const [ready, setReady] = useState(false);
  const [error, setError] = useState('');

  const stop = useCallback(() => {
    streamRef.current?.getTracks().forEach((t) => t.stop());
    streamRef.current = null;
  }, []);

  useEffect(() => {
    let cancelled = false;
    if (!navigator.mediaDevices?.getUserMedia) {
      setError('This browser cannot open the camera here. The camera needs a secure (https) connection.');
      return undefined;
    }
    navigator.mediaDevices.getUserMedia({ video: { facingMode: 'user', width: { ideal: 1280 }, height: { ideal: 960 } }, audio: false })
      .then((stream) => {
        if (cancelled) { stream.getTracks().forEach((t) => t.stop()); return; }
        streamRef.current = stream;
        const v = videoRef.current;
        if (v) { v.srcObject = stream; v.play().catch(() => {}); }
      })
      .catch((e) => setError(e?.name === 'NotAllowedError' ? 'Camera access was blocked. Allow the camera for this site and try again.' : 'No camera was found on this device.'));
    return () => { cancelled = true; stop(); };
  }, [stop]);

  const shoot = () => {
    const v = videoRef.current;
    if (!v || !v.videoWidth) return;
    const dataUrl = toSquareJpeg(v, v.videoWidth, v.videoHeight);
    stop();
    onCapture(dataUrl);
  };

  return (
    <Modal title="Take photo" onClose={onClose}
      footer={<><Button variant="secondary" onClick={onClose}>Cancel</Button><Button icon={Camera} onClick={shoot} disabled={!ready || !!error}>Capture</Button></>}>
      {error ? (
        <div className="space-y-3">
          <p className="rounded-md border border-red/30 bg-red-bg px-3 py-2 text-[13.5px] text-red">{error}</p>
          <Button variant="secondary" icon={Camera} onClick={onUseDeviceCamera}>Use the device camera app instead</Button>
        </div>
      ) : (
        <div className="mx-auto aspect-square w-full max-w-[340px] overflow-hidden rounded-md bg-pine">
          <video ref={videoRef} autoPlay playsInline muted onPlaying={() => setReady(true)} className="h-full w-full object-cover" />
        </div>
      )}
      {!error && <p className="mt-2 text-center text-[13px] text-muted">The picture is cropped to a square (1×1) like the ID photo.</p>}
    </Modal>
  );
}

/**
 * ID photo field: take a picture with the camera or upload one. `value` is a data URL (or empty);
 * onChange(dataUrl | null) is called with the new square JPEG, or null when it is removed.
 */
export default function PhotoCapture({ value, onChange, error }) {
  const fileRef = useRef(null);
  const deviceRef = useRef(null);
  const [cameraOpen, setCameraOpen] = useState(false);
  const [problem, setProblem] = useState('');

  const fromFile = async (ev) => {
    const file = ev.target.files?.[0];
    ev.target.value = ''; // allow choosing the same file again
    if (!file) return;
    setProblem('');
    try { onChange(await fileToSquareJpeg(file)); } catch (e) { setProblem(e.message || 'That file could not be used.'); }
  };

  return (
    <div className="flex flex-wrap items-start gap-4">
      <div className="flex h-32 w-32 flex-none items-center justify-center overflow-hidden rounded-md border border-dashed border-line bg-bg text-center text-[12px] text-muted">
        {value ? <img src={value} alt="ID photo" className="h-full w-full object-cover" /> : <span>1×1<br />ID photo</span>}
      </div>
      <div className="space-y-2">
        <div className="flex flex-wrap gap-2">
          <Button variant="secondary" icon={Camera} onClick={() => { setProblem(''); setCameraOpen(true); }}>{value ? 'Retake photo' : 'Take photo'}</Button>
          <Button variant="secondary" icon={Upload} onClick={() => fileRef.current?.click()}>Upload picture</Button>
          {value && <Button variant="danger" icon={Trash2} onClick={() => onChange(null)}>Remove</Button>}
        </div>
        <p className="text-[13px] text-muted">Optional. The photo is cropped to a square and printed in the 1×1 box of the certificate.</p>
        {(problem || error) && <p className="text-[13px] text-red">{problem || error}</p>}
      </div>
      <input ref={fileRef} type="file" accept="image/*" className="hidden" onChange={fromFile} />
      <input ref={deviceRef} type="file" accept="image/*" capture="user" className="hidden" onChange={(e) => { setCameraOpen(false); fromFile(e); }} />
      {cameraOpen && <CameraModal onClose={() => setCameraOpen(false)} onCapture={(d) => { onChange(d); setCameraOpen(false); }} onUseDeviceCamera={() => deviceRef.current?.click()} />}
    </div>
  );
}
