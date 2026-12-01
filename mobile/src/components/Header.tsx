import React from 'react';
import { useAuth } from '../context/AuthContext';
import { useSync } from '../context/SyncContext';
import {
  Droplets,
  Wifi,
  WifiOff,
  RefreshCw,
  UserCheck,
  BatteryMedium,
  Signal,
  ChevronDown,
} from 'lucide-react';

interface HeaderProps {
  onOpenRoleSwitcher: () => void;
  onOpenSync: () => void;
  onOpenSettings: () => void;
}

export const Header: React.FC<HeaderProps> = ({
  onOpenRoleSwitcher,
  onOpenSync,
  onOpenSettings,
}) => {
  const { user, activeRole } = useAuth();
  const { isOnline, pendingCount, isSyncing, toggleSimulatedOffline, isSimulatedOffline } = useSync();

  const getRoleLabel = () => {
    switch (activeRole) {
      case 'admin':
        return 'Admin';
      case 'field_agent':
      case 'field_officer':
        return 'Field Officer';
      case 'accountant':
        return 'Accounts';
      case 'manager':
        return 'Manager';
      case 'sales':
        return 'Sales';
      case 'customer':
        return 'Customer';
      default:
        return 'Staff';
    }
  };

  const getRoleColor = () => {
    switch (activeRole) {
      case 'admin':
        return 'border-cyan-500/40 text-cyan-400 bg-cyan-950/40';
      case 'field_agent':
      case 'field_officer':
        return 'border-amber-500/40 text-amber-400 bg-amber-950/40';
      case 'accountant':
        return 'border-emerald-500/40 text-emerald-400 bg-emerald-950/40';
      case 'sales':
        return 'border-emerald-500/40 text-emerald-400 bg-emerald-950/40';
      case 'customer':
        return 'border-purple-500/40 text-purple-400 bg-purple-950/40';
      case 'manager':
        return 'border-blue-500/40 text-blue-400 bg-blue-950/40';
      default:
        return 'border-slate-700 text-slate-300 bg-slate-900';
    }
  };

  return (
    <header className="bg-slate-950/90 backdrop-blur-xl border-b border-slate-800/80 sticky top-0 z-30 select-none">
      {/* Top Native Phone Status Bar Simulation */}
      <div className="px-5 pt-1.5 pb-0.5 flex items-center justify-between text-[11px] font-semibold text-slate-400 font-mono tracking-tight">
        <span>{new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' })}</span>
        <div className="flex items-center space-x-2 text-slate-400">
          <Signal className="w-3 h-3 text-slate-300" />
          <Wifi className="w-3 h-3 text-slate-300" />
          <div className="flex items-center space-x-0.5">
            <span className="text-[10px]">98%</span>
            <BatteryMedium className="w-3.5 h-3.5 text-emerald-400" />
          </div>
        </div>
      </div>

      {/* Main App Bar */}
      <div className="px-4 py-2.5 flex items-center justify-between">
        {/* Brand Logo & Name */}
        <div className="flex items-center space-x-2.5">
          <div className="relative">
            <div className="w-9 h-9 rounded-2xl bg-gradient-to-tr from-cyan-500 via-sky-500 to-blue-600 flex items-center justify-center shadow-lg shadow-cyan-500/25 ring-1 ring-white/20">
              <Droplets className="w-5 h-5 text-white" />
            </div>
            <span className="absolute -bottom-0.5 -right-0.5 w-2.5 h-2.5 rounded-full bg-emerald-500 ring-2 ring-slate-950"></span>
          </div>

          <div>
            <div className="flex items-center space-x-1.5">
              <span className="font-black text-sm tracking-tight text-white">SYCHAR</span>
              <span className="text-[9px] font-black uppercase tracking-wider px-1.5 py-0.2 rounded-md bg-gradient-to-r from-cyan-500/20 to-blue-500/20 text-cyan-300 border border-cyan-500/30">
                Water
              </span>
            </div>
            <p className="text-[10px] text-slate-400 font-medium tracking-tight">Utility Management Mobile</p>
          </div>
        </div>

        {/* Right Action Icons & Badges */}
        <div className="flex items-center space-x-1.5">
          {/* Network Simulator Toggle */}
          <button
            onClick={toggleSimulatedOffline}
            className={`flex items-center space-x-1 px-2 py-1 rounded-xl text-[10px] font-bold border transition-all active:scale-95 ${
              isOnline
                ? 'bg-emerald-950/40 border-emerald-500/40 text-emerald-400 shadow-sm shadow-emerald-950/50'
                : 'bg-rose-950/50 border-rose-500/40 text-rose-300 shadow-sm shadow-rose-950/50 animate-pulse'
            }`}
            title={isSimulatedOffline ? 'Simulated Offline (Tap to connect)' : 'Online (Tap to simulate offline)'}
          >
            {isOnline ? (
              <>
                <span className="w-1.5 h-1.5 rounded-full bg-emerald-400"></span>
                <span>Online</span>
              </>
            ) : (
              <>
                <WifiOff className="w-3 h-3 text-rose-400" />
                <span>Offline</span>
              </>
            )}
          </button>

          {/* Sync Manager Button */}
          <button
            onClick={onOpenSync}
            className={`relative p-2 rounded-xl border flex items-center justify-center transition-all active:scale-95 ${
              pendingCount > 0
                ? 'bg-amber-950/50 border-amber-500/50 text-amber-300 shadow-md shadow-amber-950/40 animate-pulse'
                : 'bg-slate-900 border-slate-800 text-slate-400 hover:text-white'
            }`}
            title="Offline Readings Sync Outbox"
          >
            <RefreshCw className={`w-3.5 h-3.5 ${isSyncing ? 'animate-spin text-cyan-400' : ''}`} />
            {pendingCount > 0 && (
              <span className="absolute -top-1 -right-1 w-4 h-4 rounded-full bg-amber-500 text-slate-950 text-[9px] font-black flex items-center justify-center ring-2 ring-slate-950">
                {pendingCount}
              </span>
            )}
          </button>

          {/* Role Pill Switcher */}
          <button
            onClick={onOpenRoleSwitcher}
            className={`flex items-center space-x-1 px-2.5 py-1 rounded-xl border font-bold text-[11px] transition-all active:scale-95 ${getRoleColor()}`}
          >
            <UserCheck className="w-3 h-3" />
            <span className="max-w-[70px] truncate">{getRoleLabel()}</span>
            <ChevronDown className="w-3 h-3 opacity-70" />
          </button>
        </div>
      </div>
    </header>
  );
};
