import React, { useState, useEffect } from 'react';
import { api } from '../services/api';
import { Resident } from '../types';
import {
  Users,
  Search,
  Phone,
  MessageSquare,
  Mail,
  Home,
  CheckCircle,
  AlertTriangle,
  Droplet,
  X,
} from 'lucide-react';

export const ResidentsScreen: React.FC = () => {
  const [residents, setResidents] = useState<Resident[]>([]);
  const [search, setSearch] = useState('');
  const [loading, setLoading] = useState(true);
  const [loadError, setLoadError] = useState<string | null>(null);

  useEffect(() => {
    api.getResidents()
      .then((res) => {
        setResidents(res);
        setLoadError(null);
      })
      .catch(() => setLoadError('Unable to load resident records from the server.'))
      .finally(() => setLoading(false));
  }, []);

  const filtered = residents.filter(
    (r) =>
      r.name.toLowerCase().includes(search.toLowerCase()) ||
      r.phone.includes(search) ||
      r.unit_number?.toLowerCase().includes(search.toLowerCase()) ||
      r.address?.toLowerCase().includes(search.toLowerCase())
  );

  return (
    <div className="flex-1 overflow-y-auto px-4 py-4 space-y-4 pb-24">
      {/* Title */}
      <div>
        <h2 className="text-xl font-black text-white">Estate Residents Directory</h2>
        <p className="text-xs text-slate-400">Direct resident contact, account balances & linked meters</p>
      </div>

      {/* Search Bar */}
      <div className="relative">
        <Search className="w-4 h-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2" />
        <input
          type="text"
          value={search}
          onChange={(e) => setSearch(e.target.value)}
          placeholder="Search resident name, unit #, phone..."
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

      <div className="flex items-center justify-between text-xs text-slate-400">
        <span className="font-bold text-[10px] uppercase tracking-wider">Registered Residents</span>
        <span className="font-extrabold text-cyan-400">{filtered.length} Accounts</span>
      </div>

      {/* Residents Feed */}
      <div className="space-y-3">
        {loading ? (
          <div className="py-16 text-center space-y-2">
            <Users className="w-8 h-8 text-cyan-400 animate-spin mx-auto opacity-70" />
            <p className="text-xs text-slate-500">Loading residents...</p>
          </div>
        ) : loadError ? (
          <div className="py-16 text-center space-y-2 bg-slate-900/40 rounded-3xl border border-slate-800 p-6">
            <Users className="w-8 h-8 text-rose-400 mx-auto" />
            <p className="text-xs text-rose-300 font-semibold">{loadError}</p>
          </div>
        ) : filtered.length === 0 ? (
          <div className="py-16 text-center space-y-2 bg-slate-900/40 rounded-3xl border border-slate-800 p-6">
            <Users className="w-8 h-8 text-slate-600 mx-auto" />
            <p className="text-xs text-slate-400 font-semibold">No residents matching your query.</p>
          </div>
        ) : (
          filtered.map((resident) => {
            const hasOverdue = (resident.balance || 0) > 0;

            return (
              <div
                key={resident.id}
                className="bg-slate-900/90 border border-slate-800/90 rounded-3xl p-4 shadow-lg space-y-3 hover:border-slate-700/80 transition-all"
              >
                {/* Header Info */}
                <div className="flex items-start justify-between">
                  <div className="flex items-center space-x-3">
                    <div className="w-12 h-12 rounded-2xl bg-gradient-to-tr from-slate-800 to-slate-700 p-0.5 shadow-md">
                      <div className="w-full h-full bg-slate-950 rounded-[14px] flex items-center justify-center font-black text-cyan-400 text-sm">
                        {resident.name.charAt(0)}
                      </div>
                    </div>
                    <div>
                      <h4 className="font-black text-sm text-white tracking-tight">{resident.name}</h4>
                      <div className="flex items-center space-x-1 text-slate-400 text-xs mt-0.5">
                        <Home className="w-3.5 h-3.5 text-cyan-400" />
                        <span className="font-semibold text-slate-300">{resident.unit_number || resident.account_number || '—'}</span>
                      </div>
                    </div>
                  </div>

                  {hasOverdue ? (
                    <span className="inline-flex items-center px-2.5 py-1 rounded-full text-[10px] font-black bg-rose-500/20 text-rose-300 border border-rose-500/40 font-mono">
                      Due: KES {resident.balance?.toLocaleString()}
                    </span>
                  ) : (
                    <span className="inline-flex items-center px-2.5 py-1 rounded-full text-[10px] font-black bg-emerald-500/20 text-emerald-400 border border-emerald-500/40">
                      Zero Balance
                    </span>
                  )}
                </div>

                <p className="text-xs text-slate-400 truncate">{resident.address || 'No address recorded'}</p>

                {/* Direct Action Chips */}
                <div className="flex items-center space-x-2 pt-2 border-t border-slate-800/70">
                  <a
                    href={`tel:${resident.phone}`}
                    className="flex-1 py-2.5 px-3 rounded-2xl bg-slate-800 hover:bg-slate-700 text-slate-200 font-bold text-xs flex items-center justify-center space-x-1.5 active:scale-95 transition-all shadow"
                  >
                    <Phone className="w-3.5 h-3.5 text-cyan-400" />
                    <span>Call Phone</span>
                  </a>

                  <a
                    href={`https://wa.me/${resident.phone.replace(/[^0-9]/g, '')}?text=Hello%20${encodeURIComponent(
                      resident.name
                    )},%20this%20is%20Sychar%20Water%20Suppliers.%20${
                      hasOverdue
                        ? `Your%20current%20outstanding%20water%20balance%20is%20KES%20${resident.balance}.`
                        : ''
                    }`}
                    target="_blank"
                    rel="noreferrer"
                    className="flex-1 py-2.5 px-3 rounded-2xl bg-emerald-600 hover:bg-emerald-500 text-white font-extrabold text-xs flex items-center justify-center space-x-1.5 shadow-md shadow-emerald-950/40 active:scale-95 transition-all"
                  >
                    <MessageSquare className="w-3.5 h-3.5" />
                    <span>WhatsApp</span>
                  </a>
                </div>
              </div>
            );
          })
        )}
      </div>
    </div>
  );
};
