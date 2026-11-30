import React, { useState, useEffect } from 'react';
import { useSync } from '../context/SyncContext';
import { useToast } from '../context/ToastContext';
import { api } from '../services/api';
import { Meter } from '../types';
import { QRScannerModal } from '../components/QRScannerModal';
import {
  Check,
  AlertTriangle,
  QrCode,
} from 'lucide-react';

interface RecordReadingScreenProps {
  initialMeter?: Meter | null;
  onSuccess: () => void;
}

export const RecordReadingScreen: React.FC<RecordReadingScreenProps> = ({
  initialMeter,
  onSuccess,
}) => {
  const { addOfflineReading, isOnline } = useSync();
  const { showToast } = useToast();
  const [meters, setMeters] = useState<Meter[]>([]);
  const [selectedMeterId, setSelectedMeterId] = useState<number>(initialMeter?.id || 0);
  const [currentReading, setCurrentReading] = useState<string>('');
  const [readingType, setReadingType] = useState<'actual' | 'estimated'>('actual');
  const [notes, setNotes] = useState<string>('');
  const [isScannerOpen, setIsScannerOpen] = useState<boolean>(false);
  const [isSubmitting, setIsSubmitting] = useState<boolean>(false);

  useEffect(() => {
    api.getMeters()
      .then((res) => {
        setMeters(res);
        if (!initialMeter && res.length > 0) setSelectedMeterId(res[0].id);
      })
      .catch(() => showToast('error', 'Unable to load meters', 'Check your connection and sign-in, then retry.'));
  }, [initialMeter]);

  const selectedMeter = meters.find((m) => m.id === selectedMeterId) || initialMeter || meters[0];
  const previousReading = selectedMeter?.latest_reading ?? 0;

  // Initialize or prefill reading with previous reading if empty
  useEffect(() => {
    if (selectedMeter && !currentReading) {
      // provide convenient starting point for field officers
      const initialVal = +(previousReading + 0.1).toFixed(1);
      setCurrentReading(initialVal.toString());
    }
  }, [selectedMeter]);

  const currentVal = parseFloat(currentReading);
  const consumption = !isNaN(currentVal) ? +(currentVal - previousReading).toFixed(2) : 0;
  const isLowerThanPrevious = !isNaN(currentVal) && currentVal < previousReading;
  const isAbnormallyHigh =
    consumption > (selectedMeter?.average_consumption ? selectedMeter.average_consumption * 2.5 : 50);

  const handleAdjustReading = (delta: number) => {
    const base = !isNaN(currentVal) ? currentVal : previousReading;
    const newVal = Math.max(0, +(base + delta).toFixed(1));
    setCurrentReading(newVal.toString());
  };

  const handleAddQuickNote = (tag: string) => {
    setNotes((prev) => (prev ? `${prev}, ${tag}` : tag));
  };

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!selectedMeter || isNaN(currentVal) || currentVal < 0) return;

    setIsSubmitting(true);

    try {
      await addOfflineReading({
        meter_id: selectedMeter.id,
        meter_number: selectedMeter.meter_number,
        meter_name: selectedMeter.meter_name,
        resident_name: selectedMeter.resident?.name || 'Resident',
        previous_reading: previousReading,
        reading_value: currentVal,
        consumption: Math.max(0, consumption),
        reading_date: new Date().toISOString().split('T')[0],
        reading_type: readingType,
        notes: notes || undefined,
      });

      showToast(
        'success',
        `Reading ${currentVal} m³ Recorded!`,
        isOnline ? 'Saved locally and queued for server synchronization.' : 'Saved to the local offline outbox.'
      );

      setCurrentReading('');
      setNotes('');

      setTimeout(() => {
        onSuccess();
      }, 1000);
    } catch (err: any) {
      showToast('error', 'Failed to save reading', err.message);
    } finally {
      setIsSubmitting(false);
    }
  };

  return (
    <div className="flex-1 overflow-y-auto px-4 py-4 space-y-4 pb-28">
      {/* Title & Scan Button */}
      <div className="flex items-center justify-between">
        <div>
          <h2 className="text-xl font-black text-white">Record Meter Reading</h2>
          <p className="text-xs text-slate-400">Offline field data capture & dial inspection</p>
        </div>
        <button
          onClick={() => setIsScannerOpen(true)}
          className="p-2.5 rounded-2xl bg-slate-900 border border-slate-800 text-cyan-400 hover:text-white hover:border-cyan-500/50 flex items-center space-x-1.5 shadow-md active:scale-95"
          title="Scan QR Code"
        >
          <QrCode className="w-5 h-5" />
          <span className="text-xs font-bold">Scan QR</span>
        </button>
      </div>

      {/* Meter Selector Card */}
      <div className="bg-slate-900/90 border border-slate-800 rounded-3xl p-4 shadow-xl space-y-3">
        <label className="block text-[10px] font-black text-slate-400 uppercase tracking-widest">
          Active Estate Meter
        </label>
        <select
          value={selectedMeterId}
          onChange={(e) => {
            const id = Number(e.target.value);
            setSelectedMeterId(id);
            const m = meters.find((x) => x.id === id);
            if (m) {
              setCurrentReading((m.latest_reading || 0).toString());
            }
          }}
          className="w-full px-4 py-3 rounded-2xl bg-slate-950 border border-slate-700 text-white font-mono font-bold text-sm focus:outline-none focus:border-cyan-500 shadow-inner"
        >
          {meters.map((m) => (
            <option key={m.id} value={m.id}>
              {m.meter_number} — {m.meter_name} ({m.resident?.name || 'Unassigned'})
            </option>
          ))}
        </select>

        {selectedMeter && (
          <div className="p-3.5 rounded-2xl bg-slate-950/80 border border-slate-800/80 flex items-center justify-between text-xs">
            <div>
              <span className="text-[10px] text-slate-500 uppercase tracking-wider block">Previous Reading</span>
              <div className="flex items-baseline space-x-1 mt-0.5">
                <span className="text-xl font-black text-cyan-400 font-mono">{previousReading}</span>
                <span className="text-xs text-cyan-500 font-bold font-mono">m³</span>
              </div>
            </div>

            <div className="text-right">
              <span className="text-[10px] text-slate-500 uppercase tracking-wider block">Resident</span>
              <span className="font-bold text-slate-200 truncate block max-w-[130px]">
                {selectedMeter.resident?.name || 'Unassigned'}
              </span>
            </div>
          </div>
        )}
      </div>

      {/* Main Odometer Dial Display & Input */}
      <form onSubmit={handleSubmit} className="space-y-4">
        <div className="bg-gradient-to-br from-slate-900 via-slate-900 to-slate-950 border border-slate-800 rounded-3xl p-5 shadow-2xl space-y-4">
          <div>
            <div className="flex items-center justify-between mb-2">
              <label className="text-xs font-black text-white uppercase tracking-wider">
                Current Water Dial Reading (m³)
              </label>
              <span className="text-[10px] font-bold text-cyan-400 bg-cyan-950/60 border border-cyan-800/40 px-2 py-0.5 rounded-full">
                LIVE VALIDATION
              </span>
            </div>

            {/* Simulated Mechanical Odometer Counter Box */}
            <div className="bg-slate-950 border-2 border-slate-700 focus-within:border-cyan-400 rounded-2xl p-3 shadow-inner flex items-center justify-between transition-colors">
              <input
                type="number"
                step="any"
                min="0"
                value={currentReading}
                onChange={(e) => setCurrentReading(e.target.value)}
                placeholder="0.0"
                required
                className="w-full bg-transparent text-white text-3xl font-mono font-black tracking-wider focus:outline-none placeholder:text-slate-600"
              />
              <span className="text-base font-black text-cyan-400 font-mono ml-2">m³</span>
            </div>

            {/* Quick Adjustment Steppers for Field Work */}
            <div className="grid grid-cols-4 gap-2 mt-2.5">
              {[
                { label: '-1.0', delta: -1.0 },
                { label: '+0.1', delta: +0.1 },
                { label: '+1.0', delta: +1.0 },
                { label: '+5.0', delta: +5.0 },
              ].map((step, idx) => (
                <button
                  type="button"
                  key={idx}
                  onClick={() => handleAdjustReading(step.delta)}
                  className="py-2 rounded-xl bg-slate-950 border border-slate-800 hover:border-slate-700 text-slate-300 font-mono font-bold text-xs active:scale-95 transition-all"
                >
                  {step.label}
                </button>
              ))}
            </div>
          </div>

          {/* Real-Time Consumption Feedback Card */}
          {!isNaN(currentVal) && (
            <div
              className={`p-3.5 rounded-2xl border text-xs transition-all ${
                isLowerThanPrevious
                  ? 'bg-rose-950/40 border-rose-800/60 text-rose-300'
                  : isAbnormallyHigh
                  ? 'bg-amber-950/40 border-amber-800/60 text-amber-300'
                  : 'bg-emerald-950/30 border-emerald-800/50 text-emerald-300'
              }`}
            >
              <div className="flex items-center justify-between">
                <span className="font-bold">Calculated Consumption:</span>
                <span className="font-mono font-black text-sm">
                  {consumption > 0 ? `+${consumption}` : consumption} m³
                </span>
              </div>

              {isLowerThanPrevious && (
                <div className="mt-2 pt-2 border-t border-rose-800/40 flex items-start space-x-2 text-[11px] leading-snug">
                  <AlertTriangle className="w-4 h-4 text-rose-400 shrink-0 mt-0.5" />
                  <span>
                    Warning: Current reading is lower than previous ({previousReading} m³). Check for dial rollover or
                    replacement.
                  </span>
                </div>
              )}

              {isAbnormallyHigh && (
                <div className="mt-2 pt-2 border-t border-amber-800/40 flex items-start space-x-2 text-[11px] leading-snug">
                  <AlertTriangle className="w-4 h-4 text-amber-400 shrink-0 mt-0.5" />
                  <span>Usage is substantially higher than average monthly consumption. Please verify digits.</span>
                </div>
              )}
            </div>
          )}

          {/* Reading Type Selector */}
          <div>
            <label className="block text-xs font-semibold text-slate-400 mb-1.5">Reading Type</label>
            <div className="grid grid-cols-2 gap-2">
              {[
                { id: 'actual', label: 'Actual' },
                { id: 'estimated', label: 'Estimated' },
              ].map((t) => (
                <button
                  type="button"
                  key={t.id}
                  onClick={() => setReadingType(t.id as 'actual' | 'estimated')}
                  className={`py-2 px-3 rounded-xl text-xs font-bold transition-all active:scale-95 ${
                    readingType === t.id
                      ? 'bg-cyan-500 text-slate-950 shadow-md shadow-cyan-950/40'
                      : 'bg-slate-950 border border-slate-800 text-slate-400 hover:text-slate-200'
                  }`}
                >
                  {t.label}
                </button>
              ))}
            </div>
          </div>

          {/* Field Notes & Quick Chips */}
          <div>
            <label className="block text-xs font-semibold text-slate-400 mb-1.5">Field Observations</label>
            <div className="flex items-center space-x-1.5 overflow-x-auto pb-2 no-scrollbar">
              {['Normal', 'Foggy Glass', 'Leak at Valve', 'Gate Locked', 'Dial Cracked'].map((tag) => (
                <button
                  type="button"
                  key={tag}
                  onClick={() => handleAddQuickNote(tag)}
                  className="px-2.5 py-1 rounded-xl bg-slate-950 border border-slate-800 text-[10px] font-bold text-slate-400 whitespace-nowrap hover:border-cyan-500 active:scale-95"
                >
                  + {tag}
                </button>
              ))}
            </div>
            <textarea
              rows={2}
              value={notes}
              onChange={(e) => setNotes(e.target.value)}
              placeholder="Add field inspection notes..."
              className="w-full px-3.5 py-2.5 rounded-xl bg-slate-950 border border-slate-700 text-white text-xs placeholder:text-slate-500 focus:outline-none focus:border-cyan-500"
            />
          </div>

          {/* GPS Coordinates Tag */}
        </div>

        {/* Submit Reading Button */}
        <button
          type="submit"
          disabled={isSubmitting || !selectedMeter || !currentReading}
          className="w-full py-4 rounded-3xl bg-gradient-to-r from-cyan-500 via-sky-500 to-blue-500 hover:from-cyan-400 hover:to-blue-400 text-slate-950 font-black text-sm flex items-center justify-center space-x-2 shadow-2xl shadow-cyan-950/60 active:scale-95 disabled:opacity-50 transition-all"
        >
          <Check className="w-5 h-5 stroke-[3]" />
          <span>{isSubmitting ? 'Recording Reading...' : 'Save & Commit Meter Reading'}</span>
        </button>
      </form>

      {/* QR / Barcode Scanner Modal */}
      <QRScannerModal
        isOpen={isScannerOpen}
        onClose={() => setIsScannerOpen(false)}
        meters={meters}
        onScanSuccess={(scanned) => {
          setSelectedMeterId(scanned.id);
          showToast('success', `Scanned ${scanned.meter_number}`, scanned.resident?.name || 'Meter Found');
        }}
      />
    </div>
  );
};
