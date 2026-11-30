import React, { useState, useEffect } from 'react';
import { useSync } from '../context/SyncContext';
import { api } from '../services/api';
import { Meter } from '../types';
import { ListPlus, CheckCircle2, Save, ArrowRight, Gauge, AlertCircle } from 'lucide-react';

export const BulkReadingScreen: React.FC<{ onSuccess: () => void }> = ({ onSuccess }) => {
  const { addOfflineReading } = useSync();
  const [meters, setMeters] = useState<Meter[]>([]);
  const [readings, setReadings] = useState<{ [meterId: number]: string }>({});
  const [isSaving, setIsSaving] = useState(false);
  const [savedCount, setSavedCount] = useState<number | null>(null);

  useEffect(() => {
    api.getMeters().then((res) => {
      setMeters(res.filter((m) => m.status === 'active'));
    });
  }, []);

  const handleInputChange = (meterId: number, value: string) => {
    setReadings((prev) => ({
      ...prev,
      [meterId]: value,
    }));
  };

  const handleSaveAll = async () => {
    const entries = Object.entries(readings).filter(([_, val]) => val && !isNaN(parseFloat(val)));
    if (entries.length === 0) {
      alert('Please enter at least one meter reading.');
      return;
    }

    setIsSaving(true);
    let count = 0;

    for (const [meterIdStr, readingValStr] of entries) {
      const meterId = parseInt(meterIdStr);
      const readingVal = parseFloat(readingValStr);
      const meter = meters.find((m) => m.id === meterId);

      if (meter) {
        const prev = meter.latest_reading || 0;
        await addOfflineReading({
          meter_id: meter.id,
          meter_number: meter.meter_number,
          meter_name: meter.meter_name,
          resident_name: meter.resident?.name || 'Resident',
          previous_reading: prev,
          reading_value: readingVal,
          consumption: Math.max(0, readingVal - prev),
          reading_date: new Date().toISOString().split('T')[0],
          reading_type: 'actual',
          notes: 'Route Mode Entry',
        });
        count++;
      }
    }

    setIsSaving(false);
    setSavedCount(count);
    setTimeout(() => {
      onSuccess();
    }, 1500);
  };

  return (
    <div className="flex-1 overflow-y-auto px-4 py-4 space-y-4 pb-24">
      <div className="flex items-center justify-between">
        <div>
          <h2 className="text-lg font-black text-white">Route Walk Mode</h2>
          <p className="text-xs text-slate-400">Sequential bulk meter reading for estate field officer</p>
        </div>
        <div className="w-8 h-8 rounded-xl bg-amber-500/20 border border-amber-500/40 flex items-center justify-center text-amber-400">
          <ListPlus className="w-4 h-4" />
        </div>
      </div>

      {savedCount !== null && (
        <div className="p-3.5 rounded-2xl bg-emerald-950/60 border border-emerald-500/50 text-emerald-300 text-xs font-bold flex items-center space-x-2">
          <CheckCircle2 className="w-5 h-5 text-emerald-400 shrink-0" />
          <span>Saved {savedCount} readings to offline sync queue!</span>
        </div>
      )}

      {/* Meter List with Inline Input */}
      <div className="space-y-3">
        {meters.map((meter, index) => {
          const val = readings[meter.id] || '';
          const prev = meter.latest_reading || 0;
          const numVal = parseFloat(val);
          const consumption = !isNaN(numVal) ? (numVal - prev).toFixed(1) : null;

          return (
            <div
              key={meter.id}
              className="bg-slate-900 border border-slate-800 rounded-2xl p-3.5 shadow-md space-y-2.5"
            >
              <div className="flex items-center justify-between text-xs">
                <div className="flex items-center space-x-2">
                  <span className="w-5 h-5 rounded-full bg-slate-800 text-slate-400 font-mono text-[10px] font-bold flex items-center justify-center">
                    {index + 1}
                  </span>
                  <div>
                    <h4 className="font-extrabold text-white">{meter.meter_number}</h4>
                    <p className="text-[10px] text-slate-400">{meter.resident?.name || meter.location}</p>
                  </div>
                </div>

                <div className="text-right">
                  <span className="text-[10px] text-slate-500 block">Previous</span>
                  <span className="font-mono font-bold text-slate-300">{prev} m³</span>
                </div>
              </div>

              <div className="grid grid-cols-2 gap-2 pt-1 border-t border-slate-800/60">
                <div className="relative">
                  <input
                    type="number"
                    step="any"
                    value={val}
                    onChange={(e) => handleInputChange(meter.id, e.target.value)}
                    placeholder="New Reading"
                    className="w-full px-3 py-2 rounded-xl bg-slate-950 border border-slate-700 text-white font-mono font-bold text-sm focus:outline-none focus:border-cyan-400"
                  />
                  <span className="absolute right-2.5 top-1/2 -translate-y-1/2 text-[10px] font-bold text-slate-500 font-mono">
                    m³
                  </span>
                </div>

                <div className="p-2 rounded-xl bg-slate-950 border border-slate-800/80 flex items-center justify-between text-xs font-mono">
                  <span className="text-[10px] text-slate-500">Usage:</span>
                  <span
                    className={`font-black ${
                      consumption !== null && parseFloat(consumption) < 0
                        ? 'text-rose-400'
                        : 'text-cyan-300'
                    }`}
                  >
                    {consumption !== null ? `${consumption} m³` : '—'}
                  </span>
                </div>
              </div>
            </div>
          );
        })}
      </div>

      {/* Floating Save Button */}
      <button
        onClick={handleSaveAll}
        disabled={isSaving}
        className="w-full py-3.5 rounded-2xl bg-gradient-to-r from-emerald-500 to-teal-500 text-slate-950 font-black text-sm flex items-center justify-center space-x-2 shadow-xl shadow-emerald-950/40 active:scale-98 transition-all"
      >
        <Save className="w-4 h-4 stroke-[2.5]" />
        <span>{isSaving ? 'Saving Route Entries...' : 'Save All Route Readings'}</span>
      </button>
    </div>
  );
};
