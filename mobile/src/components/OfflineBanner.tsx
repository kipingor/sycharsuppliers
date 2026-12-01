import React from 'react';
import { useSync } from '../context/SyncContext';
import { WifiOff, RefreshCw, CheckCircle2 } from 'lucide-react';

export const OfflineBanner: React.FC<{ onOpenSync: () => void }> = ({ onOpenSync }) => {
  const { isOnline, pendingCount, isSyncing, syncAllNow } = useSync();

  if (isOnline && pendingCount === 0) return null;

  return (
    <div
      className={`px-3 py-1.5 text-xs flex items-center justify-between border-b transition-all ${
        !isOnline
          ? 'bg-amber-950/60 border-amber-800/60 text-amber-200'
          : 'bg-cyan-950/50 border-cyan-800/50 text-cyan-200'
      }`}
    >
      <div className="flex items-center space-x-2">
        {!isOnline ? (
          <WifiOff className="w-3.5 h-3.5 text-amber-400 shrink-0" />
        ) : (
          <RefreshCw className="w-3.5 h-3.5 text-cyan-400 shrink-0" />
        )}
        <span className="font-medium">
          {!isOnline
            ? `Offline Mode: Readings saved locally (${pendingCount} queued)`
            : `${pendingCount} reading(s) ready to sync`}
        </span>
      </div>

      <div className="flex items-center space-x-2">
        {isOnline && pendingCount > 0 && (
          <button
            onClick={() => syncAllNow()}
            disabled={isSyncing}
            className="px-2 py-0.5 rounded bg-cyan-500 hover:bg-cyan-400 text-slate-950 font-bold text-[11px] flex items-center space-x-1 shadow"
          >
            <RefreshCw className={`w-3 h-3 ${isSyncing ? 'animate-spin' : ''}`} />
            <span>{isSyncing ? 'Syncing...' : 'Sync Now'}</span>
          </button>
        )}
        <button
          onClick={onOpenSync}
          className="text-[11px] underline font-semibold text-slate-300 hover:text-white"
        >
          View Outbox
        </button>
      </div>
    </div>
  );
};
