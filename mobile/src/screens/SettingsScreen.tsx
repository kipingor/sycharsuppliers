import React, { useState } from 'react';
import { useAuth } from '../context/AuthContext';
import { storage } from '../services/storage';
import {
  Server,
  Trash2,
  LogOut,
  CheckCircle,
  Droplets,
} from 'lucide-react';

export const SettingsScreen: React.FC<{ onLogout: () => void }> = ({ onLogout }) => {
  const { user, activeRole, logout } = useAuth();
  const [serverUrl, setServerUrl] = useState(storage.getServerUrl());
  const [savedBanner, setSavedBanner] = useState(false);

  const handleSaveServer = (e: React.FormEvent) => {
    e.preventDefault();
    storage.setServerUrl(serverUrl.trim());
    setSavedBanner(true);
    setTimeout(() => setSavedBanner(false), 2000);
  };

  const handleResetCache = () => {
    if (confirm('Clear local offline readings and cached meters?')) {
      storage.clearOfflineData();
      window.location.reload();
    }
  };

  const handleLogout = async () => {
    try {
      await logout();
    } catch {
      alert('You have been signed out on this device, but the server could not revoke the session.');
    } finally {
      onLogout();
    }
  };

  return (
    <div className="flex-1 overflow-y-auto px-4 py-4 space-y-4 pb-20">
      <div>
        <h2 className="text-lg font-black text-white">App Settings & Profile</h2>
        <p className="text-xs text-slate-400">Configuration and backend connectivity</p>
      </div>

      {savedBanner && (
        <div className="p-3 rounded-2xl bg-emerald-950/60 border border-emerald-500/50 text-emerald-300 text-xs font-bold flex items-center space-x-2">
          <CheckCircle className="w-4 h-4 text-emerald-400" />
          <span>Server URL updated successfully!</span>
        </div>
      )}

      {/* User Card */}
      <div className="p-4 rounded-3xl bg-slate-900 border border-slate-800 flex items-center space-x-3.5">
        <div className="w-12 h-12 rounded-2xl bg-gradient-to-tr from-cyan-600 to-blue-600 flex items-center justify-center text-white font-extrabold text-lg">
          {user?.name.charAt(0) || 'U'}
        </div>
        <div className="flex-1 min-w-0">
          <h4 className="font-extrabold text-sm text-white truncate">{user?.name}</h4>
          <p className="text-xs text-slate-400 truncate">{user?.email}</p>
          <span className="inline-block mt-1 text-[10px] font-bold uppercase tracking-wider px-2 py-0.5 rounded-full bg-cyan-500/20 text-cyan-300 border border-cyan-500/30">
            {activeRole.replace('_', ' ')}
          </span>
        </div>
      </div>

      {/* Backend API Server Endpoint */}
      <form onSubmit={handleSaveServer} className="p-4 rounded-3xl bg-slate-900 border border-slate-800 space-y-3">
        <div className="flex items-center space-x-2 text-xs font-bold uppercase tracking-wider text-slate-300">
          <Server className="w-4 h-4 text-cyan-400" />
          <span>Laravel Backend API URL</span>
        </div>
        <input
          type="url"
          value={serverUrl}
          onChange={(e) => setServerUrl(e.target.value)}
          placeholder="https://sycharsuppliers.com"
          className="w-full px-3.5 py-2.5 rounded-xl bg-slate-950 border border-slate-700 text-white font-mono text-xs focus:outline-none focus:border-cyan-400"
        />
        <p className="text-[11px] text-slate-400 leading-normal">
          Leave blank to use the configured default. Production uses <code className="text-cyan-400">https://sycharsuppliers.com</code>; local development uses the Vite API proxy.
        </p>
        <button
          type="submit"
          className="w-full py-2.5 rounded-xl bg-slate-800 hover:bg-slate-700 text-white font-bold text-xs shadow border border-slate-700"
        >
          Save Server Endpoint
        </button>
      </form>

      {/* Maintenance & Reset */}
      <div className="p-4 rounded-3xl bg-slate-900 border border-slate-800 space-y-3">
        <h4 className="text-xs font-extrabold uppercase tracking-wider text-slate-300">Local Storage Management</h4>
        <button
          onClick={handleResetCache}
          className="w-full py-2.5 rounded-xl bg-rose-950/40 hover:bg-rose-950/60 border border-rose-800/60 text-rose-300 text-xs font-bold flex items-center justify-center space-x-2"
        >
          <Trash2 className="w-4 h-4" />
          <span>Clear Local Offline Queue & Reset Data</span>
        </button>
      </div>

      {/* App Info */}
      <div className="p-4 rounded-3xl bg-slate-900/60 border border-slate-800 text-center space-y-1">
        <div className="flex items-center justify-center space-x-1.5 text-slate-300 text-xs font-bold">
          <Droplets className="w-4 h-4 text-cyan-400" />
          <span>SycharSuppliers Mobile</span>
        </div>
        <p className="text-[10px] text-slate-500 font-mono">v1.0.0 • Offline Engine v1.4 • React Native / PWA Ready</p>
      </div>

      {/* Logout */}
      <button
        onClick={handleLogout}
        className="w-full py-3 rounded-2xl bg-slate-800 hover:bg-slate-700 text-slate-300 font-bold text-xs flex items-center justify-center space-x-2 border border-slate-700"
      >
        <LogOut className="w-4 h-4 text-rose-400" />
        <span>Log Out of Session</span>
      </button>
    </div>
  );
};
