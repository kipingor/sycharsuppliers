import React, { useState, useEffect } from 'react';
import { api } from '../services/api';
import { Bill } from '../types';
import { Badge } from '../components/Badge';
import {
  FileText,
  Smartphone,
  Calendar,
  Eye,
} from 'lucide-react';

interface BillsScreenProps {
  onOpenStatement: (bill: Bill) => void;
  onOpenMpesaForBill: (bill: Bill) => void;
}

export const BillsScreen: React.FC<BillsScreenProps> = ({
  onOpenStatement,
  onOpenMpesaForBill,
}) => {
  const [bills, setBills] = useState<Bill[]>([]);
  const [filter, setFilter] = useState('all');
  const [loading, setLoading] = useState(true);
  const [loadError, setLoadError] = useState<string | null>(null);

  useEffect(() => {
    loadBills();
  }, [filter]);

  const loadBills = async () => {
    setLoading(true);
    api.getBills(filter)
      .then((data) => {
        setBills(data);
        setLoadError(null);
      })
      .catch(() => setLoadError('Unable to load billing statements from the server.'))
      .finally(() => setLoading(false));
  };

  const totalOutstanding = bills
    .filter((b) => b.status === 'pending' || b.status === 'overdue' || b.status === 'partially_paid')
    .reduce((acc, b) => acc + b.amount_due, 0);

  return (
    <div className="flex-1 overflow-y-auto px-4 py-4 space-y-4 pb-24">
      {/* Header Banner */}
      <div className="relative overflow-hidden rounded-3xl bg-gradient-to-br from-slate-900 via-slate-900 to-slate-800/95 border border-slate-800 p-5 shadow-2xl">
        <div className="absolute top-0 right-0 w-32 h-32 bg-cyan-500/10 rounded-full blur-2xl pointer-events-none"></div>

        <span className="text-[10px] font-black uppercase tracking-widest text-slate-400">
          Utility Billing Statements
        </span>
        <div className="flex items-baseline space-x-2 mt-1">
          <span className="text-3xl font-black text-white font-mono tracking-tight">
            KES {totalOutstanding.toLocaleString()}
          </span>
          <span className="text-xs font-bold text-amber-400">Unsettled</span>
        </div>
        <p className="text-[11px] text-slate-400 mt-1">
          {bills.filter((b) => b.status === 'overdue').length} overdue billing statements pending reconciliation
        </p>
      </div>

      {/* Filter Tabs */}
      <div className="flex items-center space-x-1.5 overflow-x-auto pb-1 no-scrollbar text-xs">
        {[
          { id: 'all', label: 'All Invoices' },
          { id: 'pending', label: 'Pending' },
          { id: 'overdue', label: 'Overdue' },
          { id: 'paid', label: 'Paid' },
        ].map((tab) => (
          <button
            key={tab.id}
            onClick={() => setFilter(tab.id)}
            className={`px-3.5 py-1.5 rounded-xl font-bold whitespace-nowrap transition-all active:scale-95 ${
              filter === tab.id
                ? 'bg-cyan-500 text-slate-950 shadow-md shadow-cyan-950/40'
                : 'bg-slate-900 border border-slate-800 text-slate-400 hover:text-slate-200'
            }`}
          >
            {tab.label}
          </button>
        ))}
      </div>

      {/* Bills Feed */}
      <div className="space-y-3">
        {loading ? (
          <div className="py-16 text-center space-y-2">
            <FileText className="w-8 h-8 text-cyan-400 animate-spin mx-auto opacity-70" />
            <p className="text-xs text-slate-500">Loading billing statements...</p>
          </div>
        ) : loadError ? (
          <div className="py-16 text-center space-y-2 bg-slate-900/40 rounded-3xl border border-slate-800 p-6">
            <FileText className="w-8 h-8 text-rose-400 mx-auto" />
            <p className="text-xs text-rose-300 font-semibold">{loadError}</p>
          </div>
        ) : bills.length === 0 ? (
          <div className="py-16 text-center space-y-2 bg-slate-900/40 rounded-3xl border border-slate-800 p-6">
            <FileText className="w-8 h-8 text-slate-600 mx-auto" />
            <p className="text-xs text-slate-400 font-semibold">No bills in this category.</p>
          </div>
        ) : (
          bills.map((bill) => (
            <div
              key={bill.id}
              className="bg-slate-900/90 border border-slate-800/90 rounded-3xl p-4 shadow-lg space-y-3 hover:border-slate-700/80 transition-all"
            >
              <div className="flex items-start justify-between">
                <div className="flex items-center space-x-3">
                  <div className="w-11 h-11 rounded-2xl bg-cyan-950/80 border border-cyan-800/40 flex items-center justify-center text-cyan-400 shadow-inner">
                    <FileText className="w-6 h-6" />
                  </div>
                  <div>
                    <h4 className="font-black text-sm text-white tracking-tight">{bill.billing_period}</h4>
                    <p className="text-xs text-slate-400 font-medium">
                      {bill.account?.name || bill.meter?.meter_number || `Account ${bill.account_id ?? '—'}`}
                    </p>
                  </div>
                </div>
                <Badge status={bill.status} />
              </div>

              {/* Breakdown Details */}
              <div className="p-3.5 rounded-2xl bg-slate-950/90 border border-slate-800/80 flex items-center justify-between text-xs">
                <div>
                  <span className="text-[10px] text-slate-500 uppercase font-bold tracking-wider block">
                    Settlement Due Date
                  </span>
                  <div className="flex items-center space-x-1.5 mt-0.5">
                    <Calendar className="w-3.5 h-3.5 text-slate-400" />
                    <span className="font-semibold text-slate-200">{bill.due_date}</span>
                  </div>
                </div>

                <div className="text-right">
                  <span className="text-[10px] text-slate-500 uppercase font-bold tracking-wider block">
                    Amount Due
                  </span>
                  <span
                    className={`font-black font-mono text-lg ${
                      bill.amount_due > 0 ? 'text-cyan-300' : 'text-slate-400'
                    }`}
                  >
                    KES {bill.amount_due.toLocaleString()}
                  </span>
                </div>
              </div>

              {/* Action Buttons */}
              <div className="pt-1 flex items-center space-x-2">
                {bill.amount_due > 0 && (
                  <button
                    onClick={() => onOpenMpesaForBill(bill)}
                    className="flex-1 py-2.5 px-3 rounded-2xl bg-emerald-500 hover:bg-emerald-400 text-slate-950 font-black text-xs flex items-center justify-center space-x-1.5 shadow-md shadow-emerald-950/40 active:scale-95"
                  >
                    <Smartphone className="w-4 h-4 stroke-[2.5]" />
                    <span>Pay via M-Pesa</span>
                  </button>
                )}

                <button
                  onClick={() => onOpenStatement(bill)}
                  className="py-2.5 px-4 rounded-2xl bg-slate-800 hover:bg-slate-700 text-slate-200 font-bold text-xs flex items-center space-x-1.5 active:scale-95"
                >
                  <Eye className="w-3.5 h-3.5 text-cyan-400" />
                  <span>Itemized Statement</span>
                </button>
              </div>
            </div>
          ))
        )}
      </div>
    </div>
  );
};
