import React, { useState, useEffect } from 'react';
import { useAuth } from '../context/AuthContext';
import { api } from '../services/api';
import { Bill, Payment, Meter } from '../types';
import { Badge } from '../components/Badge';
import {
  Droplets,
  Smartphone,
  FileText,
  CreditCard,
  User,
  History,
  TrendingDown,
  AlertCircle,
  Eye,
  CheckCircle2,
  Calendar,
  Home,
  Mail,
  Phone,
  ShieldCheck,
  Edit3,
  Receipt,
  LogOut,
  Wrench,
  HelpCircle,
} from 'lucide-react';

interface CustomerPortalScreenProps {
  onOpenMpesaForBill: (bill: Bill) => void;
  onOpenStatement: (bill: Bill) => void;
  onOpenReceipt: (receipt: any) => void;
  onOpenEditProfile: () => void;
  onLogout: () => void;
}

export const CustomerPortalScreen: React.FC<CustomerPortalScreenProps> = ({
  onOpenMpesaForBill,
  onOpenStatement,
  onOpenReceipt,
  onOpenEditProfile,
  onLogout,
}) => {
  const { customer } = useAuth();
  const [activeCustomerTab, setActiveCustomerTab] = useState<'usage' | 'bills' | 'payments' | 'profile'>('usage');
  const [myBills, setMyBills] = useState<Bill[]>([]);
  const [myPayments, setMyPayments] = useState<Payment[]>([]);
  const [myMeter, setMyMeter] = useState<Meter | null>(null);
  const [loading, setLoading] = useState(true);
  const [loadError, setLoadError] = useState<string | null>(null);

  useEffect(() => {
    loadCustomerData();
  }, [customer]);

  const loadCustomerData = async () => {
    setLoading(true);
    setLoadError(null);
    try {
      const [allBills, allPayments, allMeters] = await Promise.all([
        api.getBills(),
        api.getPayments(),
        api.getMeters(),
      ]);

      setMyMeter(allMeters[0] ?? null);
      setMyBills(allBills);
      setMyPayments(allPayments);
    } catch (error) {
      setLoadError('Unable to load your account data. Check your connection and try again.');
    } finally {
      setLoading(false);
    }
  };

  const totalDue = myBills.reduce((acc, b) => acc + b.amount_due, 0);
  const firstUnpaidBill = myBills.find((bill) => bill.amount_due > 0);

  return (
    <div className="flex-1 flex flex-col h-full overflow-hidden bg-slate-950">
      {/* Customer Header Banner */}
      <div className="p-4 bg-slate-900 border-b border-slate-800 shrink-0">
        <div className="flex items-center justify-between">
          <div className="flex items-center space-x-3">
            <div className="w-11 h-11 rounded-2xl bg-gradient-to-tr from-cyan-600 via-sky-500 to-blue-600 p-0.5 shadow-md">
              <div className="w-full h-full bg-slate-950 rounded-[14px] flex items-center justify-center font-black text-cyan-400 text-sm">
                {customer?.name.charAt(0) || 'C'}
              </div>
            </div>
            <div>
              <div className="flex items-center space-x-1.5">
                <h3 className="font-black text-sm text-white tracking-tight">{customer?.name}</h3>
                <span className="text-[9px] font-black uppercase px-2 py-0.5 rounded-full bg-cyan-500/15 text-cyan-400 border border-cyan-500/30">
                  Customer
                </span>
              </div>
              <p className="text-xs text-slate-400 font-medium">
                {customer?.address || 'Resident account'} •{' '}
                <span className="font-mono text-cyan-400 font-bold">{customer?.account_number}</span>
              </p>
            </div>
          </div>

          <button
            onClick={onOpenEditProfile}
            className="p-2 rounded-xl bg-slate-800 hover:bg-slate-700 text-slate-300 hover:text-white border border-slate-700/80 active:scale-95 transition-all"
            title="Edit My Details"
          >
            <Edit3 className="w-4 h-4 text-cyan-400" />
          </button>
        </div>

        {/* Balance Card */}
        <div className="mt-3.5 p-3.5 rounded-2xl bg-slate-950 border border-slate-800 flex items-center justify-between">
          <div>
            <span className="text-[10px] uppercase font-bold tracking-wider text-slate-500 block">
              Current Outstanding Balance
            </span>
            <div className="flex items-baseline space-x-1.5 mt-0.5">
              <span
                className={`font-mono font-black text-2xl ${
                  totalDue > 0 ? 'text-rose-400' : 'text-emerald-400'
                }`}
              >
                KES {totalDue.toLocaleString()}
              </span>
            </div>
          </div>

          {totalDue > 0 ? (
            <button
              onClick={() => firstUnpaidBill && onOpenMpesaForBill(firstUnpaidBill)}
              className="py-2 px-3.5 rounded-xl bg-emerald-500 hover:bg-emerald-400 text-slate-950 font-black text-xs flex items-center space-x-1.5 shadow-md shadow-emerald-950/40 active:scale-95"
            >
              <Smartphone className="w-3.5 h-3.5 stroke-[2.5]" />
              <span>Pay next bill</span>
            </button>
          ) : (
            <span className="text-xs font-bold text-emerald-400 flex items-center space-x-1">
              <CheckCircle2 className="w-4 h-4" />
              <span>All Cleared</span>
            </span>
          )}
        </div>

        {/* Customer Top Tabs */}
        <div className="grid grid-cols-4 gap-1.5 mt-3 pt-2 border-t border-slate-800/80 text-xs">
          {[
            { id: 'usage', label: 'My Usage', icon: Droplets },
            { id: 'bills', label: 'My Bills', icon: FileText },
            { id: 'payments', label: 'Payments', icon: CreditCard },
            { id: 'profile', label: 'Account', icon: User },
          ].map((tab) => {
            const Icon = tab.icon;
            const isActive = activeCustomerTab === tab.id;
            return (
              <button
                key={tab.id}
                onClick={() => setActiveCustomerTab(tab.id as any)}
                className={`py-2 rounded-xl font-bold flex flex-col items-center justify-center space-y-1 transition-all ${
                  isActive
                    ? 'bg-cyan-500 text-slate-950 shadow-md shadow-cyan-950/40'
                    : 'bg-slate-950 text-slate-400 hover:text-white'
                }`}
              >
                <Icon className="w-4 h-4" />
                <span className="text-[10px]">{tab.label}</span>
              </button>
            );
          })}
        </div>
      </div>

      {/* Main Tab Content */}
      <div className="flex-1 overflow-y-auto px-4 py-4 space-y-4 pb-24">
        {/* 1. USAGE TAB */}
        {activeCustomerTab === 'usage' && (
          <div className="space-y-4 animate-in fade-in">
            {/* Meter Odometer Card */}
            <div className="bg-slate-900 border border-slate-800 rounded-3xl p-5 shadow-xl space-y-4">
              <div className="flex items-center justify-between text-xs">
                <span className="text-[10px] font-bold uppercase tracking-wider text-cyan-400">
                  Registered Water Meter
                </span>
                <span className="font-mono text-slate-400">{myMeter?.meter_number || '—'}</span>
              </div>

              {/* Odometer Counter */}
              <div className="p-4 rounded-2xl bg-slate-950 border border-slate-800 text-center">
                <span className="text-[10px] uppercase font-bold tracking-wider text-slate-500 block">
                  Current Dial Reading
                </span>
                <div className="flex items-baseline justify-center space-x-1.5 mt-1">
                  <span className="text-4xl font-black text-cyan-300 font-mono tracking-tight">
                    {myMeter?.latest_reading ?? '—'}
                  </span>
                  <span className="text-sm font-bold text-cyan-500 font-mono">m³</span>
                </div>
                <p className="text-[10px] text-slate-500 mt-1">
                  {myMeter?.latest_reading_date
                    ? `Latest reading on ${myMeter.latest_reading_date}`
                    : 'No reading available'}
                </p>
              </div>

              {/* Consumption Stats */}
              <div className="grid grid-cols-2 gap-2 text-xs">
                <div className="p-3 rounded-2xl bg-slate-950/80 border border-slate-800">
                  <span className="text-[10px] text-slate-500 block">Average Consumption</span>
                  <span className="font-mono font-bold text-white text-base">
                    {myMeter?.average_consumption ? `${myMeter.average_consumption} m³` : '—'}
                  </span>
                </div>
                <div className="p-3 rounded-2xl bg-slate-950/80 border border-slate-800">
                  <span className="text-[10px] text-slate-500 block">Tariff Rate</span>
                  <span className="font-mono font-bold text-emerald-400 text-base">See bill details</span>
                </div>
              </div>
            </div>

            {/* Consumption History Table */}
            <div className="bg-slate-900 border border-slate-800 rounded-3xl p-4 shadow-xl space-y-3">
              <div className="flex items-center space-x-2">
                <History className="w-4 h-4 text-cyan-400" />
                <h4 className="font-bold text-xs text-white uppercase tracking-wider">
                  Recent Bills
                </h4>
              </div>

              <div className="space-y-2 text-xs">
                {myBills.slice(0, 3).map((bill) => (
                  <div
                    key={bill.id}
                    className="p-3 rounded-2xl bg-slate-950 border border-slate-800 flex items-center justify-between"
                  >
                    <div>
                      <p className="font-bold text-slate-200">{bill.billing_period}</p>
                      <p className="text-[10px] text-slate-500 font-mono">KES {bill.total_amount.toLocaleString()}</p>
                    </div>
                    <div className="text-right">
                      <span className="font-mono font-black text-cyan-300 text-sm">{bill.status}</span>
                      <span className="block text-[10px] text-emerald-400 font-semibold">{bill.due_date}</span>
                    </div>
                  </div>
                ))}
                {!myBills.length && <p className="text-xs text-slate-500">No billing history available.</p>}
              </div>
            </div>

            {/* Report Leak / Issue Button */}
            <div className="p-4 rounded-3xl bg-slate-900/60 border border-slate-800 flex items-center justify-between">
            <div className="flex items-center space-x-3">
                <div className="w-9 h-9 rounded-xl bg-cyan-950 border border-cyan-800 text-cyan-400 flex items-center justify-center">
                  <Wrench className="w-4 h-4" />
                </div>
                <div>
                  <p className="font-bold text-xs text-white">Notice a Pipe Leak or Low Pressure?</p>
                  <p className="text-[10px] text-slate-400">Request technician inspection</p>
                </div>
              </div>
              <span className="text-xs text-slate-500">Contact utility staff</span>
            </div>
          </div>
        )}

        {/* 2. MY BILLS TAB */}
        {loadError && (
          <div className="p-3 rounded-xl bg-rose-950/50 border border-rose-800 text-rose-300 text-xs">
            {loadError}
          </div>
        )}

        {loading && <p className="text-xs text-slate-400">Loading account data…</p>}

        {activeCustomerTab === 'bills' && (
          <div className="space-y-3 animate-in fade-in">
            <div className="flex items-center justify-between text-xs text-slate-400">
              <span className="font-bold uppercase tracking-wider text-[10px]">Your Utility Invoices</span>
              <span className="font-extrabold text-cyan-400">{myBills.length} Statements</span>
            </div>

            {myBills.map((bill) => (
              <div
                key={bill.id}
                className="bg-slate-900 border border-slate-800 rounded-3xl p-4 shadow-lg space-y-3"
              >
                <div className="flex items-start justify-between">
                  <div className="flex items-center space-x-3">
                    <div className="w-10 h-10 rounded-2xl bg-cyan-950/80 border border-cyan-800/40 flex items-center justify-center text-cyan-400">
                      <FileText className="w-5 h-5" />
                    </div>
                    <div>
                      <h4 className="font-black text-sm text-white">{bill.billing_period}</h4>
                      <p className="text-xs text-slate-400 font-mono">Invoice #{bill.id}</p>
                    </div>
                  </div>
                  <Badge status={bill.status} />
                </div>

                <div className="p-3 rounded-2xl bg-slate-950 border border-slate-800 flex items-center justify-between text-xs">
                  <div>
                    <span className="text-[10px] text-slate-500 uppercase font-bold tracking-wider block">
                      Due Date
                    </span>
                    <span className="text-slate-300 font-semibold">{bill.due_date}</span>
                  </div>

                  <div className="text-right">
                    <span className="text-[10px] text-slate-500 uppercase font-bold tracking-wider block">
                      Amount Due
                    </span>
                    <span
                      className={`font-mono font-black text-base ${
                        bill.amount_due > 0 ? 'text-rose-400' : 'text-emerald-400'
                      }`}
                    >
                      KES {bill.amount_due.toLocaleString()}
                    </span>
                  </div>
                </div>

                <div className="flex items-center space-x-2 pt-1">
                  {bill.amount_due > 0 && (
                    <button
                      onClick={() => onOpenMpesaForBill(bill)}
                      className="flex-1 py-2.5 px-3 rounded-2xl bg-emerald-500 hover:bg-emerald-400 text-slate-950 font-black text-xs flex items-center justify-center space-x-1.5 shadow-md shadow-emerald-950/40 active:scale-95"
                    >
                      <Smartphone className="w-3.5 h-3.5 stroke-[2.5]" />
                      <span>Pay KES {bill.amount_due.toLocaleString()} (M-Pesa)</span>
                    </button>
                  )}

                  <button
                    onClick={() => onOpenStatement(bill)}
                    className="py-2.5 px-3.5 rounded-2xl bg-slate-800 hover:bg-slate-700 text-slate-200 font-bold text-xs flex items-center space-x-1.5 active:scale-95"
                  >
                    <Eye className="w-3.5 h-3.5 text-cyan-400" />
                    <span>Statement</span>
                  </button>
                </div>
              </div>
            ))}
          </div>
        )}

        {/* 3. MY PAYMENTS TAB */}
        {activeCustomerTab === 'payments' && (
          <div className="space-y-3 animate-in fade-in">
            <div className="flex items-center justify-between text-xs text-slate-400">
              <span className="font-bold uppercase tracking-wider text-[10px]">Payment History</span>
              <span className="font-extrabold text-emerald-400">Reconciled</span>
            </div>

            {myPayments.map((p) => (
              <div
                key={p.id}
                className="bg-slate-900 border border-slate-800 rounded-3xl p-4 shadow-md space-y-3"
              >
                <div className="flex items-start justify-between">
                  <div className="flex items-center space-x-3">
                    <div className="w-10 h-10 rounded-2xl bg-emerald-950 border border-emerald-800 text-emerald-400 flex items-center justify-center">
                      <Receipt className="w-5 h-5" />
                    </div>
                    <div>
                      <h4 className="font-black text-sm text-white">{p.method}</h4>
                      <p className="text-xs text-emerald-400 font-mono font-bold">{p.transaction_id || p.reference || '—'}</p>
                    </div>
                  </div>
                  <span className={`inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold ${
                    p.status === 'completed'
                      ? 'bg-emerald-500/15 text-emerald-400 border border-emerald-500/30'
                      : 'bg-amber-500/15 text-amber-300 border border-amber-500/30'
                  }`}>
                    {p.status.toUpperCase()}
                  </span>
                </div>

                <div className="p-3 rounded-2xl bg-slate-950 border border-slate-800 flex items-center justify-between text-xs">
                  <div>
                    <span className="text-[10px] text-slate-500 block">Date</span>
                    <span className="text-slate-300">{p.payment_date || p.created_at || '—'}</span>
                  </div>
                  <div className="text-right">
                    <span className="text-[10px] text-slate-500 block">Amount</span>
                    <span className="font-mono font-black text-emerald-400 text-base">
                      KES {p.amount.toLocaleString()}
                    </span>
                  </div>
                </div>

                <div className="flex justify-end pt-1">
                  {p.status === 'completed' && (
                  <button
                    onClick={() =>
                      onOpenReceipt({
                        id: p.id.toString(),
                        ref: p.transaction_id || p.reference || '',
                        amount: p.amount,
                        phone: p.phone_number || customer?.phone,
                        date: p.payment_date || p.created_at || '—',
                        account: p.account?.name || customer?.name || '—',
                        accountNumber: p.account?.account_number || customer?.account_number || '—',
                        method: p.method,
                      })
                    }
                    className="py-2 px-3.5 rounded-xl bg-slate-800 hover:bg-slate-700 text-slate-200 text-xs font-bold flex items-center space-x-1.5 active:scale-95"
                  >
                    <Receipt className="w-3.5 h-3.5 text-cyan-400" />
                    <span>Download Receipt</span>
                  </button>
                  )}
                </div>
              </div>
            ))}
          </div>
        )}

        {/* 4. MY PROFILE & AMEND INFORMATION TAB */}
        {activeCustomerTab === 'profile' && (
          <div className="space-y-4 animate-in fade-in">
            <div className="bg-slate-900 border border-slate-800 rounded-3xl p-5 shadow-xl space-y-4">
              <div className="flex items-center justify-between">
                <h4 className="font-black text-sm text-white uppercase tracking-wider">
                  Customer Billing Profile
                </h4>
                <button
                  onClick={onOpenEditProfile}
                  className="py-1.5 px-3 rounded-xl bg-cyan-500 text-slate-950 font-black text-xs flex items-center space-x-1 active:scale-95"
                >
                  <Edit3 className="w-3.5 h-3.5" />
                  <span>Amend Info</span>
                </button>
              </div>

              <div className="space-y-3 text-xs">
                <div className="p-3 rounded-2xl bg-slate-950 border border-slate-800 flex justify-between">
                  <span className="text-slate-400">Account Number</span>
                  <span className="font-mono font-bold text-cyan-400">{customer?.account_number}</span>
                </div>

                <div className="p-3 rounded-2xl bg-slate-950 border border-slate-800 flex justify-between">
                  <span className="text-slate-400">Registered Name</span>
                  <span className="font-bold text-white">{customer?.name}</span>
                </div>

                <div className="p-3 rounded-2xl bg-slate-950 border border-slate-800 flex justify-between">
                  <span className="text-slate-400">Email Address</span>
                  <span className="font-semibold text-slate-200">{customer?.email}</span>
                </div>

                <div className="p-3 rounded-2xl bg-slate-950 border border-slate-800 flex justify-between">
                  <span className="text-slate-400">Mobile Phone</span>
                  <span className="font-mono text-slate-200">{customer?.phone}</span>
                </div>

                <div className="p-3 rounded-2xl bg-slate-950 border border-slate-800 flex justify-between">
                  <span className="text-slate-400">Estate Residence</span>
                  <span className="font-semibold text-slate-200">{customer?.address}</span>
                </div>

                <div className="p-3 rounded-2xl bg-slate-950 border border-slate-800 flex justify-between">
                  <span className="text-slate-400">Unit / House Number</span>
                  <span className="font-mono font-bold text-cyan-300">{customer?.unit_number || '—'}</span>
                </div>
              </div>
            </div>

            {/* Logout */}
            <button
              onClick={onLogout}
              className="w-full py-3 rounded-2xl bg-slate-900 border border-slate-800 hover:border-rose-800/80 text-rose-400 font-bold text-xs flex items-center justify-center space-x-2 active:scale-95 transition-all"
            >
              <LogOut className="w-4 h-4" />
              <span>Log Out of Customer Portal</span>
            </button>
          </div>
        )}
      </div>
    </div>
  );
};
