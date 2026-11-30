import React, { useState, useEffect } from 'react';
import { api } from '../services/api';
import { Payment } from '../types';
import { Badge } from '../components/Badge';
import {
  CreditCard,
  Smartphone,
  CheckCircle2,
  Receipt,
  PlusCircle,
  Clock,
  Search,
  Building,
  Check,
} from 'lucide-react';

interface PaymentsScreenProps {
  onOpenMpesa: () => void;
  onOpenReceipt: (receipt: any) => void;
}

export const PaymentsScreen: React.FC<PaymentsScreenProps> = ({
  onOpenMpesa,
  onOpenReceipt,
}) => {
  const [payments, setPayments] = useState<Payment[]>([]);
  const [search, setSearch] = useState('');
  const [methodFilter, setMethodFilter] = useState('all');
  const [loading, setLoading] = useState(true);
  const [loadError, setLoadError] = useState<string | null>(null);

  useEffect(() => {
    api.getPayments()
      .then((res) => {
        setPayments(res);
        setLoadError(null);
      })
      .catch(() => setLoadError('Unable to load payment records from the server.'))
      .finally(() => setLoading(false));
  }, []);

  const totalCollected = payments
    .filter((p) => p.status === 'completed')
    .reduce((acc, p) => acc + p.amount, 0);

  const filtered = payments.filter((p) => {
    const matchesSearch =
      (p.reference && p.reference.toLowerCase().includes(search.toLowerCase())) ||
      (p.phone_number && p.phone_number.includes(search)) ||
      p.method.toLowerCase().includes(search.toLowerCase());
    const matchesMethod = methodFilter === 'all' || p.method.toLowerCase() === methodFilter;
    return matchesSearch && matchesMethod;
  });

  const getMethodIcon = (method: string) => {
    if (method.toLowerCase().includes('pesa')) {
      return <Smartphone className="w-5 h-5 text-emerald-400" />;
    }
    if (method.toLowerCase().includes('bank')) {
      return <Building className="w-5 h-5 text-blue-400" />;
    }
    return <CreditCard className="w-5 h-5 text-amber-400" />;
  };

  return (
    <div className="flex-1 overflow-y-auto px-4 py-4 space-y-4 pb-24">
      {/* Hero Collection Card */}
      <div className="relative overflow-hidden rounded-3xl bg-gradient-to-br from-emerald-950/70 via-slate-900 to-slate-900 border border-emerald-900/50 p-5 shadow-2xl">
        <div className="absolute top-0 right-0 w-32 h-32 bg-emerald-500/10 rounded-full blur-2xl pointer-events-none"></div>

        <span className="text-[10px] font-black uppercase tracking-widest text-emerald-400">
          Reconciled Water Revenue
        </span>
        <div className="flex items-baseline space-x-2 mt-1">
          <span className="text-3xl font-black text-white font-mono tracking-tight">
            KES {totalCollected.toLocaleString()}
          </span>
          <span className="text-xs font-bold text-emerald-400">Verified</span>
        </div>
        <p className="text-[11px] text-slate-400 mt-1">
          M-Pesa STK Push Express & Bank Wire Automated Reconciliations
        </p>
      </div>

      {/* Primary Action Button */}
      <button
        onClick={onOpenMpesa}
        className="w-full py-4 rounded-3xl bg-gradient-to-r from-emerald-500 via-emerald-400 to-teal-400 text-slate-950 font-black text-sm flex items-center justify-center space-x-2 shadow-xl shadow-emerald-950/40 active:scale-95 transition-all"
      >
        <Smartphone className="w-5 h-5 stroke-[2.5]" />
        <span>Initiate M-Pesa STK Push Payment</span>
      </button>

      {/* Search & Method Filters */}
      <div className="space-y-2">
        <div className="relative">
          <Search className="w-4 h-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2" />
          <input
            type="text"
            value={search}
            onChange={(e) => setSearch(e.target.value)}
            placeholder="Search M-Pesa ref code, phone..."
            className="w-full pl-10 pr-4 py-2.5 rounded-2xl bg-slate-900 border border-slate-800 text-white text-xs placeholder:text-slate-500 focus:outline-none focus:border-emerald-500"
          />
        </div>

        <div className="flex items-center space-x-1.5 overflow-x-auto pb-1 no-scrollbar text-xs">
          {[
            { id: 'all', label: 'All Channels' },
            { id: 'm-pesa', label: 'M-Pesa' },
            { id: 'bank transfer', label: 'Bank Wire' },
            { id: 'cheque', label: 'Cheque' },
          ].map((tab) => (
            <button
              key={tab.id}
              onClick={() => setMethodFilter(tab.id)}
              className={`px-3 py-1.5 rounded-xl font-bold whitespace-nowrap transition-all active:scale-95 ${
                methodFilter === tab.id
                  ? 'bg-emerald-500 text-slate-950 shadow-md shadow-emerald-950/40'
                  : 'bg-slate-900 border border-slate-800 text-slate-400 hover:text-slate-200'
              }`}
            >
              {tab.label}
            </button>
          ))}
        </div>
      </div>

      {/* Payment Transactions Feed */}
      <div className="space-y-3">
        {loading ? (
          <div className="py-16 text-center space-y-2">
            <Receipt className="w-8 h-8 text-emerald-400 animate-spin mx-auto opacity-70" />
            <p className="text-xs text-slate-500">Loading payment ledger...</p>
          </div>
        ) : loadError ? (
          <div className="py-16 text-center space-y-2 bg-slate-900/40 rounded-3xl border border-slate-800 p-6">
            <Receipt className="w-8 h-8 text-rose-400 mx-auto" />
            <p className="text-xs text-rose-300 font-semibold">{loadError}</p>
          </div>
        ) : filtered.length === 0 ? (
          <div className="py-16 text-center space-y-2 bg-slate-900/40 rounded-3xl border border-slate-800 p-6">
            <Receipt className="w-8 h-8 text-slate-600 mx-auto" />
            <p className="text-xs text-slate-400 font-semibold">No payments matching your query.</p>
          </div>
        ) : (
          filtered.map((payment) => (
            <div
              key={payment.id}
              className="bg-slate-900/90 border border-slate-800/90 rounded-3xl p-4 shadow-lg space-y-3 hover:border-slate-700/80 transition-all"
            >
              <div className="flex items-start justify-between">
                <div className="flex items-center space-x-3">
                  <div className="w-11 h-11 rounded-2xl bg-emerald-950/80 border border-emerald-800/40 flex items-center justify-center shadow-inner">
                    {getMethodIcon(payment.method)}
                  </div>
                  <div>
                    <h4 className="font-black text-sm text-white">{payment.method}</h4>
                    <p className="text-xs text-emerald-400 font-mono font-bold tracking-wider">
                      {payment.reference || '—'}
                    </p>
                  </div>
                </div>
                <Badge status={payment.reconciliation_status || 'reconciled'} />
              </div>

              {/* Amount & Time */}
              <div className="p-3 rounded-2xl bg-slate-950/90 border border-slate-800/80 flex items-center justify-between text-xs">
                <div>
                  <span className="text-[10px] text-slate-500 uppercase font-bold tracking-wider block">
                    Recorded Date
                  </span>
                  <span className="text-slate-300 font-medium">
                    {payment.payment_date || payment.created_at || '—'}
                  </span>
                </div>

                <div className="text-right">
                  <span className="text-[10px] text-slate-500 uppercase font-bold tracking-wider block">
                    Amount Settled
                  </span>
                  <span className="font-mono font-black text-emerald-400 text-base">
                    +KES {payment.amount.toLocaleString()}
                  </span>
                </div>
              </div>

              {/* Receipt View Button */}
              <div className="flex justify-end pt-1">
                <button
                  disabled={payment.status !== 'completed'}
                  onClick={() =>
                    onOpenReceipt({
                      id: payment.id.toString(),
                      ref: payment.transaction_id || payment.reference || '—',
                      amount: payment.amount,
                      phone: payment.phone_number,
                      date: payment.payment_date || payment.created_at || '—',
                      account: payment.account?.name || '—',
                      accountNumber: payment.account?.account_number || '—',
                      method: payment.method,
                    })
                  }
                  className="py-2 px-3.5 rounded-xl bg-slate-800 hover:bg-slate-700 text-slate-200 text-xs font-bold flex items-center space-x-1.5 active:scale-95 transition-all disabled:opacity-40 disabled:cursor-not-allowed"
                >
                  <Receipt className="w-3.5 h-3.5 text-cyan-400" />
                  <span>{payment.status === 'completed' ? 'Official Receipt' : 'Not confirmed'}</span>
                </button>
              </div>
            </div>
          ))
        )}
      </div>
    </div>
  );
};
