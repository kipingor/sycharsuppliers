import React, { useState, useEffect } from 'react';
import { X, QrCode, Flashlight, CheckCircle2, ScanLine } from 'lucide-react';
import { Meter } from '../types';

interface QRScannerModalProps {
  isOpen: boolean;
  onClose: () => void;
  meters: Meter[];
  onScanSuccess: (meter: Meter) => void;
}

export const QRScannerModal: React.FC<QRScannerModalProps> = ({
  isOpen,
  onClose,
  meters,
  onScanSuccess,
}) => {
  const [flashlight, setFlashlight] = useState(false);
  const [detectedMeter, setDetectedMeter] = useState<Meter | null>(null);

  if (!isOpen) return null;

  const handleSimulateScan = (meter: Meter) => {
    setDetectedMeter(meter);
    setTimeout(() => {
      onScanSuccess(meter);
      onClose();
      setDetectedMeter(null);
    }, 600);
  };

  return (
    <div className="fixed inset-0 z-50 bg-slate-950 flex flex-col justify-between animate-in fade-in">
      {/* Top Bar */}
      <div className="px-5 py-4 flex items-center justify-between z-10 bg-gradient-to-b from-slate-950/90 to-transparent">
        <div>
          <span className="text-[10px] font-extrabold uppercase tracking-widest text-cyan-400">
            Field Scanner
          </span>
          <h3 className="text-sm font-black text-white">Scan Meter QR / Barcode</h3>
        </div>
        <div className="flex items-center space-x-2">
          <button
            onClick={() => setFlashlight(!flashlight)}
            className={`p-2 rounded-full border transition-colors ${
              flashlight
                ? 'bg-amber-400 text-slate-950 border-amber-300'
                : 'bg-slate-900 text-slate-300 border-slate-800'
            }`}
          >
            <Flashlight className="w-4 h-4" />
          </button>
          <button
            onClick={onClose}
            className="p-2 rounded-full bg-slate-900 text-slate-300 border border-slate-800 hover:text-white"
          >
            <X className="w-4 h-4" />
          </button>
        </div>
      </div>

      {/* Viewfinder Target */}
      <div className="flex-1 flex flex-col items-center justify-center px-6 relative">
        <div className="relative w-64 h-64 rounded-3xl border-2 border-cyan-400/80 bg-slate-900/40 backdrop-blur-sm flex items-center justify-center overflow-hidden shadow-2xl">
          {/* Laser Scanning Line Animation */}
          <div className="absolute inset-x-0 h-1 bg-gradient-to-r from-transparent via-cyan-400 to-transparent shadow-[0_0_12px_#38bdf8] animate-[bounce_2s_infinite]"></div>

          {/* Corner Guides */}
          <div className="absolute top-3 left-3 w-6 h-6 border-t-4 border-l-4 border-cyan-400 rounded-tl-lg"></div>
          <div className="absolute top-3 right-3 w-6 h-6 border-t-4 border-r-4 border-cyan-400 rounded-tr-lg"></div>
          <div className="absolute bottom-3 left-3 w-6 h-6 border-b-4 border-l-4 border-cyan-400 rounded-bl-lg"></div>
          <div className="absolute bottom-3 right-3 w-6 h-6 border-b-4 border-r-4 border-cyan-400 rounded-br-lg"></div>

          {detectedMeter ? (
            <div className="p-4 text-center animate-in zoom-in-95">
              <CheckCircle2 className="w-12 h-12 text-emerald-400 mx-auto mb-2" />
              <p className="font-mono font-black text-white text-sm">{detectedMeter.meter_number}</p>
              <p className="text-xs text-emerald-400 font-semibold">Meter Identified!</p>
            </div>
          ) : (
            <div className="text-center p-4">
              <QrCode className="w-12 h-12 text-cyan-400/70 mx-auto mb-2 animate-pulse" />
              <p className="text-xs font-semibold text-slate-300">Align Tag Inside Frame</p>
              <p className="text-[10px] text-slate-500 mt-0.5">Supports 2D QR & 1D Barcodes</p>
            </div>
          )}
        </div>
      </div>

      {/* Quick Estate Tags to Test Immediate Scan */}
      <div className="p-5 bg-gradient-to-t from-slate-950 via-slate-900 to-transparent border-t border-slate-800/80 space-y-3">
        <div className="flex items-center justify-between text-xs text-slate-400">
          <span className="font-bold uppercase tracking-wider text-[10px]">Tap to Simulate Barcode Detection:</span>
          <span className="text-[10px] text-cyan-400">Instant Recognition</span>
        </div>

        <div className="grid grid-cols-2 gap-2 max-h-36 overflow-y-auto pr-1">
          {meters.slice(0, 6).map((m) => (
            <button
              key={m.id}
              onClick={() => handleSimulateScan(m)}
              className="p-2.5 rounded-xl bg-slate-950 border border-slate-800 hover:border-cyan-500 text-left transition-all active:scale-95 group"
            >
              <div className="flex items-center justify-between">
                <span className="font-mono font-bold text-xs text-white group-hover:text-cyan-400">
                  {m.meter_number}
                </span>
                <ScanLine className="w-3.5 h-3.5 text-slate-500 group-hover:text-cyan-400" />
              </div>
              <p className="text-[10px] text-slate-400 truncate mt-0.5">
                {m.resident?.name || m.location}
              </p>
            </button>
          ))}
        </div>
      </div>
    </div>
  );
};
