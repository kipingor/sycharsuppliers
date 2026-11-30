import React from 'react';
import { useSync } from '../context/SyncContext';
import {
  RefreshCw,
  Wifi,
  WifiOff,
  CheckCircle2,
  Trash2,
  Clock,
  ArrowRight,
  Database,
  CloudUpload,
} from 'lucide-react';

export const SyncScreen: React.FC = () => {
  const {
    isOnline,
    isSimulatedOffline,
    toggleSimulatedOffline,
    pendingReadings,
    pendingCount,
    isSyncing,
    syncProgress,
    syncLogs,
    syncAllNow,
    removeReading,
  } = useSync();

  return (
    <div className="flex-1 overflow-y-auto px-4 py-4 space-y-4 pb-20">
      {/* Header Info */}
      <div className="flex items-center justify-between">
        <div>
          <h2 className="text-lg font-black text-white">Offline Sync Manager</h2>
          <p className="text-xs text-slate-400">Manage outbox readings captured without cellular signal</p>
        </div>
        <div className="w-10 h-10 rounded-2xl bg-cyan-950 border border-cyan-800/40 flex items-center justify-center text-cyan-400">
          <Database className="w-5 h-5" />
        </div>
      </div>

      {/* Network Mode Card */}
      <div className="p-4 rounded-3xl bg-slate-900 border border-slate-800 space-y-3">
        <div className="flex items-center justify-between">
          <div className="flex items-center space-x-2.5">
            {isOnline ? (
              <div className="w-8 h-8 rounded-xl bg-emerald-500/20 text-emerald-400 flex items-center justify-center">
                <Wifi className="w-4 h-4" />
              </div>
            ) : (
              <div className="w-8 h-8 rounded-xl bg-rose-500/20 text-rose-400 flex items-center justify-center">
                <WifiOff className="w-4 h-4" />
              </div>
            )}
            <div>
              <p className="font-extrabold text-sm text-white">{isOnline ? 'Connected to Network' : 'Working Offline'}</p>
              <p className="text-[10px] text-slate-400">
                {isOnline ? 'Readings auto-sync to Sychar database' : 'Readings securely stored in device SQLite cache'}
              </p>
            </div>
          </div>

          <button
            onClick={toggleSimulatedOffline}
            className={`px-3 py-1.5 rounded-xl text-xs font-bold border transition-colors ${
              isSimulatedOffline
                ? 'bg-rose-950/60 border-rose-600 text-rose-300'
                : 'bg-slate-800 border-slate-700 text-slate-300 hover:text-white'
            }`}
          >
            {isSimulatedOffline ? 'Go Online' : 'Simulate Offline'}
          </button>
        </div>

        {/* Sync Action Button */}
        {pendingCount > 0 && (
          <button
            onClick={() => syncAllNow()}
            disabled={isSyncing || !isOnline}
            className="w-full mt-2 py-3 rounded-2xl bg-gradient-to-r from-cyan-500 to-blue-500 hover:from-cyan-400 hover:to-blue-400 text-slate-950 font-black text-sm flex items-center justify-center space-x-2 shadow-lg shadow-cyan-950/40 disabled:opacity-50"
          >
            <CloudUpload className={`w-4 h-4 ${isSyncing ? 'animate-bounce' : ''}`} />
            <span>{isSyncing ? `Uploading Outbox (${syncProgress}%)...` : `Upload & Sync ${pendingCount} Readings Now`}</span>
          </button>
        )}
      </div>

      {/* Outbox Queue List */}
      <div className="space-y-3">
        <div className="flex items-center justify-between text-xs">
          <span className="font-extrabold uppercase tracking-wider text-slate-300">
            Outbox Queue ({pendingCount})
          </span>
          <span className="text-slate-500 text-[11px]">Ready for batch upload</span>
        </div>

        {pendingReadings.length === 0 ? (
          <div className="p-8 rounded-3xl bg-slate-900/60 border border-slate-800 text-center space-y-2">
            <CheckCircle2 className="w-8 h-8 text-emerald-400 mx-auto" />
            <h4 className="font-bold text-white text-sm">All Clear! No Pending Readings</h4>
            <p className="text-xs text-slate-400">
              Readings you take while offline will appear here and upload automatically once reconnected.
            </p>
          </div>
        ) : (
          pendingReadings.map((reading) => (
            <div
              key={reading.id}
              className="p-3.5 rounded-2xl bg-slate-900 border border-slate-800 shadow-md space-y-2"
            >
              <div className="flex items-start justify-between">
                <div>
                  <h4 className="font-extrabold text-sm text-white font-mono">{reading.meter_number}</h4>
                  <p className="text-xs text-slate-400">{reading.resident_name}</p>
                </div>
                <button
                  onClick={() => removeReading(reading.id)}
                  className="p-1 text-slate-500 hover:text-rose-400"
                  title="Discard Reading"
                >
                  <Trash2 className="w-4 h-4" />
                </button>
              </div>

              <div className="p-2 rounded-xl bg-slate-950 border border-slate-800/80 flex items-center justify-between text-xs font-mono">
                <div>
                  <span className="text-[10px] text-slate-500 block">Dial Reading</span>
                  <span className="font-black text-cyan-300 text-sm">{reading.reading_value} m³</span>
                </div>
                <div className="text-right">
                  <span className="text-[10px] text-slate-500 block">Consumption</span>
                  <span className="font-bold text-emerald-400">+{reading.consumption} m³</span>
                </div>
              </div>

              {reading.photo_base64 && (
                <div className="text-[10px] text-emerald-400 font-semibold flex items-center space-x-1">
                  <CheckCircle2 className="w-3 h-3" />
                  <span>Photo dial proof attached</span>
                </div>
              )}
            </div>
          ))
        )}
      </div>

      {/* Sync History Audit Trail */}
      {syncLogs.length > 0 && (
        <div className="p-4 rounded-3xl bg-slate-900/80 border border-slate-800 space-y-3">
          <h3 className="font-extrabold text-xs text-slate-300 uppercase tracking-wider">Recent Sync Logs</h3>
          <div className="space-y-2">
            {syncLogs.slice(0, 4).map((log) => (
              <div
                key={log.id}
                className="p-2.5 rounded-xl bg-slate-950 border border-slate-800/80 flex items-center justify-between text-xs"
              >
                <div>
                  <p className="font-semibold text-slate-200">{log.details}</p>
                  <p className="text-[10px] text-slate-500">{log.timestamp}</p>
                </div>
                <span className="text-[10px] font-bold text-emerald-400 px-2 py-0.5 rounded-full bg-emerald-500/10 border border-emerald-500/30">
                  Synced
                </span>
              </div>
            ))}
          </div>
        </div>
      )}
    </div>
  );
};
