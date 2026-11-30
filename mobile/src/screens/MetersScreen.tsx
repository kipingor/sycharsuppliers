import React, { useState, useEffect } from 'react';
import { api } from '../services/api';
import { Meter } from '../types';
import { Badge } from '../components/Badge';
import { QRScannerModal } from '../components/QRScannerModal';
import {
  Search,
  Gauge,
  MapPin,
  User,
  PlusCircle,
  QrCode,
  Filter,
  ArrowRight,
  TrendingUp,
  X,
  Phone,
  Droplet,
} from 'lucide-react';

interface MetersScreenProps {
  onSelectMeter: (meter: Meter) => void;
  onRecordReadingForMeter: (meter: Meter) => void;
}

export const MetersScreen: React.FC<MetersScreenProps> = ({
  onSelectMeter,
  onRecordReadingForMeter,
}) => {
  const [meters, setMeters] = useState<Meter[]>([]);
  const [search, setSearch] = useState('');
  const [statusFilter, setStatusFilter] = useState('all');
  const [loading, setLoading] = useState(true);
  const [loadError, setLoadError] = useState<string | null>(null);
  const [isScannerOpen, setIsScannerOpen] = useState(false);

  useEffect(() => {
    loadMeters();
  }, [search, statusFilter]);

  const loadMeters = async () => {
    setLoading(true);
    api.getMeters(search, statusFilter)
      .then((data) => {
        setMeters(data);
        setLoadError(null);
      })
      .catch(() => setLoadError('Unable to load meter records from the server.'))
      .finally(() => setLoading(false));
  };

  return (
    <div className="flex-1 overflow-y-auto px-4 py-4 space-y-3.5 pb-24">
      {/* Search & Scan Action Bar */}
      <div className="flex items-center space-x-2">
        <div className="flex-1 relative">
          <Search className="w-4 h-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2" />
          <input
            type="text"
            value={search}
            onChange={(e) => setSearch(e.target.value)}
            placeholder="Search meter number, resident, plot..."
            className="w-full pl-10 pr-9 py-3 rounded-2xl bg-slate-900 border border-slate-800 text-white text-xs placeholder:text-slate-500 focus:outline-none focus:border-cyan-500 shadow-inner"
          />
          {search && (
            <button
              onClick={() => setSearch('')}
              className="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 hover:text-white"
            >
              <X className="w-4 h-4" />
            </button>
          )}
        </div>

        <button
          onClick={() => setIsScannerOpen(true)}
          className="p-3 rounded-2xl bg-gradient-to-tr from-cyan-600 to-blue-600 text-white shadow-lg shadow-cyan-950/50 active:scale-95 transition-transform"
          title="Scan QR / Barcode Tag"
        >
          <QrCode className="w-5 h-5" />
        </button>
      </div>

      {/* Filter Chips Bar */}
      <div className="flex items-center space-x-1.5 overflow-x-auto pb-1 no-scrollbar text-xs">
        {[
          { id: 'all', label: 'All Meters' },
          { id: 'active', label: 'Active' },
          { id: 'faulty', label: 'Faulty' },
          { id: 'replaced', label: 'Replaced' },
        ].map((tab) => (
          <button
            key={tab.id}
            onClick={() => setStatusFilter(tab.id.split(' ')[0])}
            className={`px-3.5 py-1.5 rounded-xl font-bold whitespace-nowrap transition-all active:scale-95 ${
              statusFilter === tab.id.split(' ')[0]
                ? 'bg-cyan-500 text-slate-950 shadow-md shadow-cyan-950/40'
                : 'bg-slate-900 border border-slate-800 text-slate-400 hover:text-slate-200'
            }`}
          >
            {tab.label}
          </button>
        ))}
      </div>

      {/* Meters Feed */}
      <div className="space-y-3">
        {loading ? (
          <div className="py-16 text-center space-y-2">
            <Gauge className="w-8 h-8 text-cyan-400 animate-spin mx-auto opacity-70" />
            <p className="text-xs text-slate-500">Loading estate meters...</p>
          </div>
        ) : loadError ? (
          <div className="py-16 text-center space-y-2 bg-slate-900/40 rounded-3xl border border-slate-800 p-6">
            <Gauge className="w-8 h-8 text-rose-400 mx-auto" />
            <p className="text-xs text-rose-300 font-semibold">{loadError}</p>
          </div>
        ) : meters.length === 0 ? (
          <div className="py-16 text-center space-y-2 bg-slate-900/40 rounded-3xl border border-slate-800 p-6">
            <Gauge className="w-8 h-8 text-slate-600 mx-auto" />
            <p className="text-xs text-slate-400 font-semibold">No meters found matching your filter</p>
          </div>
        ) : (
          meters.map((meter) => (
            <div
              key={meter.id}
              className="bg-slate-900/90 border border-slate-800/90 rounded-3xl p-4 shadow-lg hover:border-slate-700/80 transition-all space-y-3"
            >
              {/* Header */}
              <div className="flex items-start justify-between">
                <div className="flex items-center space-x-3">
                  <div className="w-11 h-11 rounded-2xl bg-cyan-950/80 border border-cyan-800/40 flex items-center justify-center text-cyan-400 font-mono text-xs font-black shadow-inner">
                    <Gauge className="w-6 h-6" />
                  </div>
                  <div>
                    <h4 className="font-black text-sm text-white font-mono tracking-wide">{meter.meter_number}</h4>
                    <p className="text-xs text-slate-400 font-medium">{meter.meter_name}</p>
                  </div>
                </div>
                <Badge status={meter.status} />
              </div>

              {/* Location & Resident */}
              <div className="pt-2 border-t border-slate-800/70 grid grid-cols-2 gap-2 text-xs">
                <div className="flex items-center space-x-1.5 text-slate-300">
                  <User className="w-3.5 h-3.5 text-cyan-400 shrink-0" />
                  <span className="truncate font-semibold">{meter.resident?.name || 'Unassigned'}</span>
                </div>
                <div className="flex items-center space-x-1.5 text-slate-400">
                  <MapPin className="w-3.5 h-3.5 text-slate-500 shrink-0" />
                  <span className="truncate">{meter.location || 'Perimeter'}</span>
                </div>
              </div>

              {/* Dial Display Indicator Box */}
              <div className="p-3 rounded-2xl bg-slate-950/90 border border-slate-800/80 flex items-center justify-between">
                <div>
                  <span className="text-[10px] text-slate-500 uppercase font-bold tracking-wider block">
                    Last Reading ({meter.latest_reading_date || 'Recent'})
                  </span>
                  <div className="flex items-baseline space-x-1 mt-0.5">
                    <span className="font-mono font-black text-xl text-cyan-300 tracking-tight">
                      {meter.latest_reading ?? '0.0'}
                    </span>
                    <span className="text-xs text-cyan-500 font-bold font-mono">m³</span>
                  </div>
                </div>

                <div className="text-right">
                  <span className="text-[10px] text-slate-500 uppercase font-bold tracking-wider block">
                    Monthly Average
                  </span>
                  <span className="text-xs font-bold text-slate-300 font-mono">
                    {meter.average_consumption ? `~${meter.average_consumption} m³/mo` : '—'}
                  </span>
                </div>
              </div>

              {/* Action Buttons */}
              <div className="pt-1 flex items-center space-x-2">
                <button
                  onClick={() => onRecordReadingForMeter(meter)}
                  className="flex-1 py-2.5 px-3 rounded-2xl bg-gradient-to-r from-cyan-600 via-sky-600 to-blue-600 hover:from-cyan-500 hover:to-blue-500 text-white font-black text-xs flex items-center justify-center space-x-1.5 shadow-md shadow-cyan-950/40 active:scale-95"
                >
                  <PlusCircle className="w-4 h-4" />
                  <span>Enter Reading</span>
                </button>

                <button
                  onClick={() => onSelectMeter(meter)}
                  className="py-2.5 px-4 rounded-2xl bg-slate-800 hover:bg-slate-700 text-slate-200 font-bold text-xs flex items-center space-x-1.5 active:scale-95"
                >
                  <span>Details</span>
                  <ArrowRight className="w-3.5 h-3.5" />
                </button>
              </div>
            </div>
          ))
        )}
      </div>

      {/* QR Scanner Modal */}
      <QRScannerModal
        isOpen={isScannerOpen}
        onClose={() => setIsScannerOpen(false)}
        meters={meters}
        onScanSuccess={(scanned) => {
          onRecordReadingForMeter(scanned);
        }}
      />
    </div>
  );
};
