import React from 'react';
import { X, CheckCircle, Share2, Printer, Droplets } from 'lucide-react';

interface ReceiptModalProps {
  isOpen: boolean;
  onClose: () => void;
  receipt: {
    id: string;
    ref: string;
    amount: number;
    phone?: string;
    date: string;
    account: string;
    accountNumber: string;
    method?: string;
  } | null;
}

export const ReceiptModal: React.FC<ReceiptModalProps> = ({ isOpen, onClose, receipt }) => {
  if (!isOpen || !receipt) return null;

  const handleShare = () => {
    if (navigator.share) {
      navigator.share({
        title: `Sychar Water Receipt ${receipt.ref}`,
        text: `Official Sychar Water Payment Receipt\nRef: ${receipt.ref}\nAmount: KES ${receipt.amount.toLocaleString()}\nAccount: ${receipt.accountNumber}\nDate: ${receipt.date}`,
      });
    } else {
      alert(`Receipt details copied!\nRef: ${receipt.ref}\nAmount: KES ${receipt.amount.toLocaleString()}`);
    }
  };

  return (
    <div className="fixed inset-0 z-50 bg-slate-950/80 backdrop-blur-sm flex items-end sm:items-center justify-center p-0 sm:p-4 animate-in fade-in">
      <div className="w-full max-w-sm bg-slate-900 border border-slate-800 rounded-t-3xl sm:rounded-3xl p-5 shadow-2xl relative">
        <button
          onClick={onClose}
          className="absolute top-4 right-4 p-1.5 rounded-full bg-slate-800 text-slate-400 hover:text-white"
        >
          <X className="w-5 h-5" />
        </button>

        {/* Receipt Box */}
        <div className="bg-slate-950 border border-slate-800 rounded-2xl p-4 mb-4">
          <div className="flex items-center justify-between border-b border-slate-800 pb-3 mb-3">
            <div className="flex items-center space-x-2">
              <div className="w-7 h-7 rounded-lg bg-cyan-600 flex items-center justify-center">
                <Droplets className="w-4 h-4 text-white" />
              </div>
              <div>
                <p className="font-extrabold text-xs text-white">SYCHAR WATER</p>
                <p className="text-[10px] text-slate-400">Payment Receipt</p>
              </div>
            </div>
            <div className="text-right">
              <span className="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-bold bg-emerald-500/20 text-emerald-400 border border-emerald-500/30">
                PAID
              </span>
            </div>
          </div>

          <div className="text-center py-2 border-b border-slate-800 mb-3">
            <p className="text-xs text-slate-400">Amount Paid</p>
            <p className="text-2xl font-black text-white tracking-tight mt-0.5">
              KES {receipt.amount.toLocaleString()}
            </p>
            <p className="text-[10px] text-emerald-400 font-mono mt-0.5">Reference: {receipt.ref}</p>
          </div>

          <div className="space-y-2 text-xs">
            <div className="flex justify-between">
              <span className="text-slate-400">Account Name</span>
              <span className="font-semibold text-slate-200">{receipt.account}</span>
            </div>
            <div className="flex justify-between">
              <span className="text-slate-400">Account Number</span>
              <span className="font-semibold text-cyan-400 font-mono">{receipt.accountNumber}</span>
            </div>
            {receipt.phone && (
              <div className="flex justify-between">
                <span className="text-slate-400">Phone / Sender</span>
                <span className="font-mono text-slate-300">{receipt.phone}</span>
              </div>
            )}
            <div className="flex justify-between">
              <span className="text-slate-400">Date & Time</span>
              <span className="text-slate-300">{receipt.date}</span>
            </div>
            <div className="flex justify-between">
              <span className="text-slate-400">Payment Channel</span>
              <span className="font-semibold text-emerald-400">{receipt.method || 'M-Pesa Express'}</span>
            </div>
          </div>
        </div>

        {/* Action Buttons */}
        <div className="grid grid-cols-2 gap-2">
          <button
            onClick={handleShare}
            className="py-2.5 px-3 rounded-xl bg-slate-800 hover:bg-slate-700 text-white text-xs font-bold flex items-center justify-center space-x-1.5 border border-slate-700"
          >
            <Share2 className="w-3.5 h-3.5 text-cyan-400" />
            <span>Share Receipt</span>
          </button>
          <button
            onClick={onClose}
            className="py-2.5 px-3 rounded-xl bg-cyan-500 hover:bg-cyan-400 text-slate-950 text-xs font-black flex items-center justify-center space-x-1.5"
          >
            <span>Done</span>
          </button>
        </div>
      </div>
    </div>
  );
};
