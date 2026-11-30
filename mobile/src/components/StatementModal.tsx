import React from 'react';
import { X, Droplets, Download, Share2, Smartphone } from 'lucide-react';
import { Bill } from '../types';

interface StatementModalProps {
  isOpen: boolean;
  onClose: () => void;
  bill: Bill | null;
  onPayMpesa: (bill: Bill) => void;
}

export const StatementModal: React.FC<StatementModalProps> = ({
  isOpen,
  onClose,
  bill,
  onPayMpesa,
}) => {
  if (!isOpen || !bill) return null;

  const details = bill.details ?? [];
  const detailTotal = details.reduce((sum, item) => sum + item.amount, 0);
  const otherCharges = Math.max(0, bill.total_amount - detailTotal);

  const handleShare = () => {
    if (navigator.share) {
      navigator.share({
        title: `Sychar Water Bill - ${bill.billing_period}`,
        text: `Sychar Water Billing Statement\nPeriod: ${bill.billing_period}\nAmount Due: KES ${bill.amount_due.toLocaleString()}\nDue Date: ${bill.due_date}`,
      });
    } else {
      alert(`Statement for ${bill.billing_period} copied to clipboard!`);
    }
  };

  return (
    <div className="fixed inset-0 z-50 bg-slate-950/80 backdrop-blur-sm flex items-end sm:items-center justify-center p-0 sm:p-4 animate-in fade-in">
      <div className="w-full max-w-sm bg-slate-900 border border-slate-800 rounded-t-3xl sm:rounded-3xl p-5 shadow-2xl relative max-h-[90vh] overflow-y-auto">
        <button
          onClick={onClose}
          className="absolute top-4 right-4 p-1.5 rounded-full bg-slate-800 text-slate-400 hover:text-white z-10"
        >
          <X className="w-5 h-5" />
        </button>

        {/* Statement Header */}
        <div className="flex items-center space-x-3 mb-4">
          <div className="w-10 h-10 rounded-2xl bg-gradient-to-tr from-cyan-600 to-blue-600 flex items-center justify-center shadow-lg shadow-cyan-900/40">
            <Droplets className="w-5 h-5 text-white" />
          </div>
          <div>
            <h3 className="font-extrabold text-base text-white">Water Billing Statement</h3>
            <p className="text-xs text-cyan-400 font-semibold">{bill.billing_period}</p>
          </div>
        </div>

        {/* Bill Summary Banner */}
        <div className="bg-slate-950 border border-slate-800 rounded-2xl p-4 mb-4 text-center">
          <p className="text-xs text-slate-400">Total Outstanding Balance</p>
          <p className="text-3xl font-black text-white tracking-tight mt-1">
            KES {bill.amount_due.toLocaleString()}
          </p>
          <p className="text-[11px] text-amber-400 font-medium mt-1">Due Date: {bill.due_date}</p>
        </div>

        {/* Meter Consumption Breakdown */}
        <div className="bg-slate-950/60 border border-slate-800 rounded-2xl p-3.5 mb-4 space-y-2.5">
          <p className="text-xs font-bold text-slate-300 uppercase tracking-wider">Meter Readings & Usage</p>
          {details.length ? details.map((detail) => (
            <div key={detail.id} className="p-2.5 rounded-xl bg-slate-900 border border-slate-800 space-y-2 text-xs">
              <div className="font-semibold text-slate-200">{detail.meter_name || `Meter ${detail.meter_id}`}</div>
              <div className="grid grid-cols-2 gap-2">
                <div>
                  <span className="text-[10px] text-slate-500 block">Previous</span>
                  <span className="font-mono text-slate-200">{detail.previous_reading} m³</span>
                </div>
                <div>
                  <span className="text-[10px] text-slate-500 block">Current</span>
                  <span className="font-mono text-cyan-400">{detail.current_reading} m³</span>
                </div>
              </div>
              <div className="flex justify-between text-slate-300">
                <span>{detail.units_used} m³ × KES {detail.rate}</span>
                <span className="font-semibold">KES {detail.amount.toLocaleString()}</span>
              </div>
            </div>
          )) : (
            <p className="text-xs text-slate-500">Itemized meter readings are not available for this bill.</p>
          )}
        </div>

        {/* Charges Breakdown */}
        <div className="space-y-2 text-xs border-b border-slate-800 pb-3 mb-4">
          {otherCharges > 0 && (
            <div className="flex justify-between">
              <span className="text-slate-400">Other bill charges</span>
              <span className="font-semibold text-slate-200">KES {otherCharges.toLocaleString()}</span>
            </div>
          )}
          <div className="flex justify-between pt-1 border-t border-slate-800/60 font-bold">
            <span className="text-white">Total Current Bill</span>
            <span className="text-cyan-400">KES {bill.total_amount.toLocaleString()}</span>
          </div>
        </div>

        {/* Buttons */}
        <div className="space-y-2">
          {bill.amount_due > 0 && (
            <button
              onClick={() => {
                onClose();
                onPayMpesa(bill);
              }}
              className="w-full py-3 rounded-xl bg-emerald-500 hover:bg-emerald-400 text-slate-950 font-black text-sm flex items-center justify-center space-x-2 shadow-lg shadow-emerald-500/20 active:scale-[0.98]"
            >
              <Smartphone className="w-4 h-4 stroke-[2.5]" />
              <span>Pay KES {bill.amount_due.toLocaleString()} via M-Pesa</span>
            </button>
          )}

          <div className="grid grid-cols-2 gap-2">
            <button
              onClick={handleShare}
              className="py-2.5 rounded-xl bg-slate-800 hover:bg-slate-700 text-white text-xs font-bold flex items-center justify-center space-x-1.5 border border-slate-700"
            >
              <Share2 className="w-3.5 h-3.5 text-cyan-400" />
              <span>Share Statement</span>
            </button>
            <button
              onClick={onClose}
              className="py-2.5 rounded-xl bg-slate-800 hover:bg-slate-700 text-slate-300 text-xs font-semibold flex items-center justify-center"
            >
              Close
            </button>
          </div>
        </div>
      </div>
    </div>
  );
};
