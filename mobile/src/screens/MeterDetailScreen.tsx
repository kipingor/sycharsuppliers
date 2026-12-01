import React, { useEffect, useState } from 'react';
import { Meter, MeterReading } from '../types';
import { api } from '../services/api';
import { Badge } from '../components/Badge';
import {
  ArrowLeft,
  Gauge,
  User,
  Phone,
  MessageSquare,
  MapPin,
  PlusCircle,
  History,
} from 'lucide-react';

interface MeterDetailScreenProps {
  meter: Meter;
  onBack: () => void;
  onRecordReading: (meter: Meter) => void;
  onOpenStatement?: () => void;
}

export const MeterDetailScreen: React.FC<MeterDetailScreenProps> = ({
  meter,
  onBack,
  onRecordReading,
  onOpenStatement,
}) => {
  const [readings, setReadings] = useState<MeterReading[]>([]);
  const [readingsError, setReadingsError] = useState<string | null>(null);

  useEffect(() => {
    let active = true;
    api.getMeterReadings(meter.id)
      .then((data) => {
        if (active) {
          setReadings(data);
          setReadingsError(null);
        }
      })
      .catch(() => {
        if (active) setReadingsError('Unable to load meter reading history.');
      });

    return () => {
      active = false;
    };
  }, [meter.id]);

  return (
    <div className="flex-1 overflow-y-auto px-4 py-4 space-y-4 pb-20">
      {/* Top Bar */}
      <div className="flex items-center justify-between">
        <button
          onClick={onBack}
          className="p-2 rounded-xl bg-slate-900 border border-slate-800 text-slate-300 hover:text-white flex items-center space-x-1"
        >
          <ArrowLeft className="w-4 h-4" />
          <span className="text-xs font-semibold">Back</span>
        </button>
        <Badge status={meter.status} />
      </div>

      {/* Main Meter Hero */}
      <div className="bg-slate-900 border border-slate-800 rounded-3xl p-5 shadow-xl">
        <div className="flex items-center space-x-3 mb-3">
          <div className="w-12 h-12 rounded-2xl bg-cyan-950 border border-cyan-800/50 flex items-center justify-center text-cyan-400 font-bold">
            <Gauge className="w-7 h-7" />
          </div>
          <div>
            <h3 className="font-black text-lg text-white font-mono">{meter.meter_number}</h3>
            <p className="text-xs text-slate-400 font-medium">{meter.meter_name}</p>
          </div>
        </div>

        {/* Current Reading Hero Banner */}
        <div className="mt-4 p-4 rounded-2xl bg-slate-950 border border-slate-800/80 text-center">
          <span className="text-xs text-slate-400 font-semibold uppercase tracking-wider block">
            Latest Recorded Reading
          </span>
          <div className="flex items-baseline justify-center space-x-1.5 mt-1">
            <span className="text-4xl font-black text-cyan-300 font-mono tracking-tight">
              {meter.latest_reading ?? '0.0'}
            </span>
            <span className="text-sm font-bold text-cyan-500">m³</span>
          </div>
          <p className="text-[11px] text-slate-500 mt-1">Recorded on {meter.latest_reading_date || 'Current Cycle'}</p>
        </div>

        {/* Primary Action Button */}
        <button
          onClick={() => onRecordReading(meter)}
          className="w-full mt-4 py-3 rounded-2xl bg-gradient-to-r from-cyan-600 to-blue-600 hover:from-cyan-500 hover:to-blue-500 text-white font-black text-sm flex items-center justify-center space-x-2 shadow-lg shadow-cyan-950/40 active:scale-98"
        >
          <PlusCircle className="w-4 h-4" />
          <span>Record New Meter Reading</span>
        </button>
      </div>

      {/* Linked Resident & Account Contact */}
      <div className="p-4 rounded-3xl bg-slate-900/90 border border-slate-800 space-y-3">
        <div className="flex items-center justify-between">
          <span className="text-xs font-extrabold uppercase tracking-wider text-slate-400">Linked Resident</span>
          <span className="text-[11px] font-mono font-semibold text-cyan-400">
            {meter.account?.account_number || '—'}
          </span>
        </div>

        <div className="flex items-center justify-between pt-1">
          <div className="flex items-center space-x-2.5">
            <div className="w-9 h-9 rounded-xl bg-slate-800 flex items-center justify-center text-slate-300">
              <User className="w-5 h-5 text-cyan-400" />
            </div>
            <div>
              <p className="text-sm font-bold text-white">{meter.resident?.name || 'Unassigned'}</p>
              <p className="text-[11px] text-slate-400">{meter.location || 'No location recorded'}</p>
            </div>
          </div>

          {meter.resident?.phone && (
            <div className="flex items-center space-x-2">
              <a
                href={`tel:${meter.resident.phone}`}
                className="p-2 rounded-xl bg-emerald-950/60 border border-emerald-800/50 text-emerald-400 hover:text-white"
                title="Call Resident"
              >
                <Phone className="w-4 h-4" />
              </a>
              <a
                href={`https://wa.me/${meter.resident.phone.replace(/[^0-9]/g, '')}?text=Hello%20${encodeURIComponent(
                  meter.resident.name
                )},%20this%20is%20Sychar%20Water%20Suppliers.`}
                target="_blank"
                rel="noreferrer"
                className="p-2 rounded-xl bg-emerald-600 text-white shadow"
                title="WhatsApp Resident"
              >
                <MessageSquare className="w-4 h-4" />
              </a>
            </div>
          )}
        </div>
      </div>

      {/* Historical Consumption Table */}
      <div className="p-4 rounded-3xl bg-slate-900/90 border border-slate-800 space-y-3">
        <div className="flex items-center justify-between">
          <div className="flex items-center space-x-2">
            <History className="w-4 h-4 text-cyan-400" />
            <h4 className="text-xs font-extrabold text-white uppercase tracking-wider">Consumption History</h4>
          </div>
          <span className="text-[10px] text-slate-400">Recent readings</span>
        </div>

        <div className="space-y-2">
          {readingsError && <p className="text-xs text-rose-300">{readingsError}</p>}
          {readings.map((reading) => (
            <div
              key={reading.id}
              className="p-3 rounded-2xl bg-slate-950/70 border border-slate-800/60 flex items-center justify-between text-xs"
            >
              <div>
                <p className="font-bold text-slate-200">{reading.reading_date}</p>
                <p className="text-[10px] text-slate-500 font-mono">Dial: {reading.reading_value.toFixed(1)} m³</p>
              </div>
              <div className="text-right">
                <span className="font-mono font-black text-cyan-300 text-sm">{reading.consumption.toFixed(1)} m³</span>
                <span className="block text-[10px] text-slate-400 font-semibold">{reading.reading_type}</span>
              </div>
            </div>
          ))}
          {!readingsError && readings.length === 0 && (
            <p className="text-xs text-slate-500">No reading history available.</p>
          )}
        </div>
      </div>
    </div>
  );
};
