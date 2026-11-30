import React, { useState, useEffect } from 'react';
import { useAuth } from '../context/AuthContext';
import { useSync } from '../context/SyncContext';
import { api } from '../services/api';
import {
  Droplets,
  DollarSign,
  Gauge,
  PlusCircle,
  Smartphone,
  RefreshCw,
  TrendingUp,
  AlertTriangle,
  ArrowRight,
  CheckCircle2,
  ListPlus,
  FileText,
  Activity,
  Layers,
  ChevronRight,
  ShieldCheck,
  QrCode,
} from 'lucide-react';
import { TabType } from '../components/BottomNav';

interface DashboardScreenProps {
  onNavigate: (tab: TabType) => void;
  onOpenMpesa: () => void;
  onOpenSync: () => void;
  onSelectMeter: (meterId: number) => void;
  onOpenScanner?: () => void;
}

export const DashboardScreen: React.FC<DashboardScreenProps> = ({
  onNavigate,
  onOpenMpesa,
  onOpenSync,
  onSelectMeter,
  onOpenScanner,
}) => {
  const { user, activeRole } = useAuth();
  const { pendingCount, isOnline } = useSync();
  const [metrics, setMetrics] = useState({
    total_meters: 0,
    active_meters: 0,
    total_residents: 0,
    total_billed: 0,
    total_collected: 0,
    outstanding_balance: 0,
    collection_rate: 0,
  });
  const [loadError, setLoadError] = useState<string | null>(null);

  useEffect(() => {
    api.getDashboardSummary()
      .then((res) => {
        if (res?.metrics) setMetrics((current) => ({ ...current, ...res.metrics }));
        setLoadError(null);
      })
      .catch(() => setLoadError('Unable to load current operational metrics.'));
  }, []);

  return (
    <div className="flex-1 overflow-y-auto px-4 py-4 space-y-4 pb-24">
      {/* Hero Welcome Card */}
      <div className="relative overflow-hidden rounded-3xl bg-gradient-to-br from-slate-900 via-slate-900/95 to-slate-800/90 border border-slate-800/90 p-5 shadow-2xl">
        {/* Ambient Gradient Glows */}
        <div className="absolute -top-12 -right-12 w-44 h-44 bg-cyan-500/15 rounded-full blur-3xl pointer-events-none"></div>
        <div className="absolute -bottom-10 -left-10 w-36 h-36 bg-blue-600/10 rounded-full blur-2xl pointer-events-none"></div>

        <div className="flex items-start justify-between relative z-10">
          <div>
            <div className="inline-flex items-center space-x-1 px-2.5 py-0.5 rounded-full bg-cyan-500/10 border border-cyan-500/20 text-cyan-400 text-[10px] font-bold uppercase tracking-wider mb-1.5">
              <span className="w-1.5 h-1.5 rounded-full bg-cyan-400 animate-pulse"></span>
              <span>{activeRole === 'customer' ? 'Resident Portal' : 'Utility Operations'}</span>
            </div>
            <h2 className="text-xl font-black text-white tracking-tight">
              Hello, {user?.name.split(' ')[0] || 'Officer'}
            </h2>
            <p className="text-xs text-slate-400 mt-0.5">Sychar Estate Water Scheme • Zone A</p>
          </div>

          <div className="w-11 h-11 rounded-2xl bg-gradient-to-tr from-cyan-600 to-blue-600 p-0.5 shadow-lg shadow-cyan-950/60">
            <div className="w-full h-full bg-slate-950 rounded-[14px] flex items-center justify-center font-black text-cyan-400 text-sm">
              {user?.name.charAt(0) || 'S'}
            </div>
          </div>
        </div>

        {/* Resident Hero Consumption or Estate Reservoir Meter */}
        {activeRole === 'customer' && (
          <div className="mt-4 p-4 rounded-2xl bg-slate-950/80 border border-slate-800 relative z-10">
            <div className="flex items-center justify-between text-xs text-slate-400 mb-1">
              <span>My Water Meter (Villa 14)</span>
              <span className="text-[10px] font-bold text-emerald-400 px-2 py-0.5 rounded-full bg-emerald-500/10 border border-emerald-500/20">
                ACTIVE
              </span>
            </div>
            <div className="flex items-baseline space-x-2">
              <span className="text-3xl font-black text-white font-mono tracking-tight">342.5</span>
              <span className="text-sm font-bold text-cyan-400 font-mono">m³</span>
            </div>
            <div className="mt-2 flex items-center justify-between text-[11px] text-slate-400 pt-2 border-t border-slate-800/80">
              <span>This Cycle: +18.2 m³</span>
              <span className="text-emerald-400 font-semibold">Bill Paid (Zero Balance)</span>
            </div>
          </div>
        )}
      </div>

      {/* Primary Action Buttons */}
      <div className="grid grid-cols-2 gap-3">
        {activeRole === 'customer' ? (
          <>
            <button
              onClick={onOpenMpesa}
              className="p-4 rounded-3xl bg-gradient-to-tr from-emerald-600 via-emerald-500 to-teal-500 text-slate-950 font-black shadow-lg shadow-emerald-950/40 active:scale-95 transition-all flex flex-col justify-between"
            >
              <div className="w-10 h-10 rounded-2xl bg-white/20 flex items-center justify-center mb-3">
                <Smartphone className="w-5 h-5 text-slate-950 stroke-[2.5]" />
              </div>
              <div className="text-left">
                <p className="text-base font-extrabold text-slate-950">Pay via M-Pesa</p>
                <p className="text-[11px] text-emerald-950 font-semibold opacity-90">Instant STK Prompt</p>
              </div>
            </button>

            <button
              onClick={() => onNavigate('bills')}
              className="p-4 rounded-3xl bg-slate-900 border border-slate-800 hover:border-slate-700 text-white shadow-lg active:scale-95 transition-all flex flex-col justify-between"
            >
              <div className="w-10 h-10 rounded-2xl bg-cyan-950/80 border border-cyan-800/40 flex items-center justify-center mb-3 text-cyan-400">
                <FileText className="w-5 h-5" />
              </div>
              <div className="text-left">
                <p className="text-base font-extrabold text-white">My Statement</p>
                <p className="text-[11px] text-slate-400">Breakdown & receipts</p>
              </div>
            </button>
          </>
        ) : (
          <>
            <button
              onClick={() => onNavigate('record')}
              className="p-4 rounded-3xl bg-gradient-to-tr from-cyan-600 via-sky-500 to-blue-600 text-white font-black shadow-lg shadow-cyan-950/40 active:scale-95 transition-all flex flex-col justify-between"
            >
              <div className="w-10 h-10 rounded-2xl bg-white/20 flex items-center justify-center mb-3">
                <PlusCircle className="w-5 h-5 text-white stroke-[2.5]" />
              </div>
              <div className="text-left">
                <p className="text-base font-black text-white">Record Reading</p>
                <p className="text-[11px] text-cyan-100 font-semibold">Camera Dial Proof</p>
              </div>
            </button>

            <button
              onClick={() => onNavigate('bulk')}
              className="p-4 rounded-3xl bg-slate-900 border border-slate-800 hover:border-slate-700 text-white shadow-lg active:scale-95 transition-all flex flex-col justify-between"
            >
              <div className="w-10 h-10 rounded-2xl bg-amber-950/80 border border-amber-800/40 flex items-center justify-center mb-3 text-amber-400">
                <ListPlus className="w-5 h-5" />
              </div>
              <div className="text-left">
                <p className="text-base font-black text-white">Route Walk</p>
                <p className="text-[11px] text-slate-400">Rapid Bulk Entry</p>
              </div>
            </button>
          </>
        )}
      </div>

      {/* Main Operational Metrics Grid */}
      <div className="space-y-3">
        <div className="flex items-center justify-between">
          <span className="font-extrabold text-xs text-slate-300 uppercase tracking-wider">
            Estate Utility Metrics
          </span>
          <span className="text-[11px] text-cyan-400 font-bold">
            {new Date().toLocaleDateString(undefined, { month: 'long', year: 'numeric' })}
          </span>
        </div>

        <div className="grid grid-cols-2 gap-3">
          {/* Total Billed */}
          <div className="p-4 rounded-3xl bg-slate-900/90 border border-slate-800/90 shadow-md">
            <div className="flex items-center justify-between text-slate-400 mb-1.5">
              <span className="text-xs font-semibold">Billed Water</span>
              <Droplets className="w-4 h-4 text-cyan-400" />
            </div>
            <p className="text-lg font-black text-white font-mono tracking-tight">
              KES {metrics.total_billed.toLocaleString()}
            </p>
          </div>

          {/* Total Collected */}
          <div className="p-4 rounded-3xl bg-slate-900/90 border border-slate-800/90 shadow-md">
            <div className="flex items-center justify-between text-slate-400 mb-1.5">
              <span className="text-xs font-semibold">Total Collected</span>
              <DollarSign className="w-4 h-4 text-emerald-400" />
            </div>
            <p className="text-lg font-black text-emerald-400 font-mono tracking-tight">
              KES {metrics.total_collected.toLocaleString()}
            </p>
            <div className="mt-1.5 text-[10px] text-emerald-500 font-bold">
              {metrics.collection_rate}% collection efficiency
            </div>
          </div>

          {/* Overdue Debt */}
          <div className="p-4 rounded-3xl bg-slate-900/90 border border-slate-800/90 shadow-md">
            <div className="flex items-center justify-between text-slate-400 mb-1.5">
              <span className="text-xs font-semibold">Outstanding Debt</span>
              <AlertTriangle className="w-4 h-4 text-rose-400" />
            </div>
            <p className="text-lg font-black text-rose-400 font-mono tracking-tight">
              KES {metrics.outstanding_balance.toLocaleString()}
            </p>
            <span className="mt-1.5 block text-[10px] text-slate-400">Current account balance</span>
          </div>

          {/* Active Meters */}
          <div className="p-4 rounded-3xl bg-slate-900/90 border border-slate-800/90 shadow-md">
            <div className="flex items-center justify-between text-slate-400 mb-1.5">
              <span className="text-xs font-semibold">Active Meters</span>
              <Gauge className="w-4 h-4 text-cyan-400" />
            </div>
            <p className="text-lg font-black text-white font-mono tracking-tight">
              {metrics.active_meters} <span className="text-xs text-slate-500 font-normal">/ {metrics.total_meters}</span>
            </p>
            <span className="mt-1.5 block text-[10px] text-slate-400">
              {metrics.total_meters - metrics.active_meters} inactive
            </span>
          </div>
        </div>
      </div>

      {loadError && (
        <p className="p-3 rounded-xl bg-rose-950/50 border border-rose-800 text-rose-300 text-xs">
          {loadError}
        </p>
      )}

      {/* Offline Outbox Banner */}
      {pendingCount > 0 && (
        <div className="p-4 rounded-3xl bg-amber-950/40 border border-amber-800/60 shadow-lg flex items-center justify-between">
          <div className="flex items-center space-x-3">
            <div className="w-10 h-10 rounded-2xl bg-amber-500/20 border border-amber-500/40 flex items-center justify-center text-amber-400">
              <RefreshCw className="w-5 h-5 animate-spin" />
            </div>
            <div>
              <p className="font-bold text-xs text-white">{pendingCount} Offline Readings Queued</p>
              <p className="text-[10px] text-amber-300">Ready to synchronize with database</p>
            </div>
          </div>
          <button
            onClick={onOpenSync}
            className="px-3 py-2 rounded-xl bg-amber-500 hover:bg-amber-400 text-slate-950 font-black text-xs shadow-md"
          >
            Review Outbox
          </button>
        </div>
      )}
    </div>
  );
};
