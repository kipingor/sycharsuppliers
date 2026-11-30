import React, { useState, useEffect } from 'react';
import { useAuth } from '../context/AuthContext';
import { useToast } from '../context/ToastContext';
import {
  X,
  User,
  Mail,
  Phone,
  Home,
  Save,
  Sparkles,
} from 'lucide-react';

interface CustomerOnboardingModalProps {
  isOpen: boolean;
  onClose: () => void;
  isFirstLogin?: boolean;
}

export const CustomerOnboardingModal: React.FC<CustomerOnboardingModalProps> = ({
  isOpen,
  onClose,
  isFirstLogin = false,
}) => {
  const { customer, updateCustomerInfo } = useAuth();
  const { showToast } = useToast();

  const [name, setName] = useState('');
  const [email, setEmail] = useState('');
  const [phone, setPhone] = useState('');
  const [address, setAddress] = useState('');
  const [isSaving, setIsSaving] = useState(false);

  useEffect(() => {
    if (customer) {
      setName(customer.name || '');
      setEmail(customer.email || '');
      setPhone(customer.phone || '');
      setAddress(customer.address || '');
    }
  }, [customer, isOpen]);

  if (!isOpen || !customer) return null;

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    setIsSaving(true);

    try {
      await updateCustomerInfo({
        name,
        address,
      });

      showToast('success', 'Profile Updated Successfully!', 'Your customer billing information has been confirmed.');
      setIsSaving(false);
      onClose();
    } catch (err: any) {
      showToast('error', 'Update Failed', err.message);
      setIsSaving(false);
    }
  };

  return (
    <div className="fixed inset-0 z-50 bg-slate-950/85 backdrop-blur-md flex items-end sm:items-center justify-center p-0 sm:p-4 animate-in fade-in">
      <div className="w-full max-w-md bg-slate-900 border border-slate-800 rounded-t-3xl sm:rounded-3xl p-5 shadow-2xl relative max-h-[92vh] overflow-y-auto">
        {!isFirstLogin && (
          <button
            onClick={onClose}
            className="absolute top-4 right-4 p-2 rounded-full bg-slate-800 text-slate-400 hover:text-white z-10"
          >
            <X className="w-4 h-4" />
          </button>
        )}

        {/* Header */}
        <div className="flex items-center space-x-3 mb-4">
          <div className="w-11 h-11 rounded-2xl bg-gradient-to-tr from-cyan-600 via-sky-500 to-blue-600 flex items-center justify-center text-white shadow-lg shadow-cyan-950/60">
            {isFirstLogin ? <Sparkles className="w-6 h-6" /> : <User className="w-6 h-6" />}
          </div>
          <div>
            <h3 className="font-black text-base text-white">
              {isFirstLogin ? 'Welcome! Confirm Your Details' : 'Amend Customer Information'}
            </h3>
            <p className="text-xs text-cyan-400 font-medium">
              Account: <span className="font-mono">{customer.account_number}</span>
            </p>
          </div>
        </div>

        <p className="text-xs text-slate-300 mb-4 bg-slate-950/60 border border-slate-800 p-3 rounded-2xl leading-relaxed">
          Ensure your contact and unit details are correct to receive digital PDF water statements and automated M-Pesa receipts.
        </p>

        {/* Profile Update Form */}
        <form onSubmit={handleSubmit} className="space-y-3.5">
          {/* Full Name */}
          <div>
            <label className="block text-xs font-semibold text-slate-400 mb-1">Full Legal Name</label>
            <div className="relative">
              <User className="w-4 h-4 text-slate-500 absolute left-3.5 top-1/2 -translate-y-1/2" />
              <input
                type="text"
                value={name}
                onChange={(e) => setName(e.target.value)}
                required
                placeholder="e.g. Grace Mwangi"
                className="w-full pl-10 pr-3.5 py-2.5 rounded-2xl bg-slate-950 border border-slate-700 text-white text-xs font-semibold focus:outline-none focus:border-cyan-400"
              />
            </div>
          </div>

          {/* Email Address */}
          <div>
            <label className="block text-xs font-semibold text-slate-400 mb-1">Email Address (for PDF statements)</label>
            <div className="relative">
              <Mail className="w-4 h-4 text-slate-500 absolute left-3.5 top-1/2 -translate-y-1/2" />
              <input
                type="email"
                value={email}
                readOnly
                placeholder="grace.mwangi@gmail.com"
                className="w-full pl-10 pr-3.5 py-2.5 rounded-2xl bg-slate-950 border border-slate-700 text-white text-xs font-semibold focus:outline-none focus:border-cyan-400"
              />
            </div>
          </div>

          {/* Mobile Phone */}
          <div>
            <label className="block text-xs font-semibold text-slate-400 mb-1">M-Pesa Mobile Number</label>
            <div className="relative">
              <Phone className="w-4 h-4 text-slate-500 absolute left-3.5 top-1/2 -translate-y-1/2" />
              <input
                type="tel"
                value={phone}
                readOnly
                placeholder="+254 7XX XXX XXX"
                className="w-full pl-10 pr-3.5 py-2.5 rounded-2xl bg-slate-950 border border-slate-700 text-white text-xs font-mono font-semibold focus:outline-none focus:border-cyan-400"
              />
            </div>
          </div>

          {/* Physical Address / Court & Unit */}
          <div className="grid grid-cols-3 gap-2">
            <div className="col-span-2">
              <label className="block text-xs font-semibold text-slate-400 mb-1">Estate Court / Building</label>
              <div className="relative">
                <Home className="w-4 h-4 text-slate-500 absolute left-3.5 top-1/2 -translate-y-1/2" />
                <input
                  type="text"
                  value={address}
                  onChange={(e) => setAddress(e.target.value)}
                  placeholder="e.g. Sychar Estate, Block B"
                  className="w-full pl-10 pr-3 py-2.5 rounded-2xl bg-slate-950 border border-slate-700 text-white text-xs font-semibold focus:outline-none focus:border-cyan-400"
                />
              </div>
            </div>

            <div>
              <label className="block text-xs font-semibold text-slate-400 mb-1">Unit / Villa #</label>
              <input
                type="text"
                value={customer.unit_number || '—'}
                readOnly
                className="w-full px-3 py-2.5 rounded-2xl bg-slate-950 border border-slate-700 text-white text-xs font-bold font-mono focus:outline-none focus:border-cyan-400"
              />
            </div>
          </div>

          {/* Action Buttons */}
          <div className="pt-2">
            <button
              type="submit"
              disabled={isSaving}
              className="w-full py-3.5 rounded-2xl bg-gradient-to-r from-cyan-500 via-sky-500 to-blue-500 hover:from-cyan-400 hover:to-blue-400 text-slate-950 font-black text-sm flex items-center justify-center space-x-2 shadow-xl shadow-cyan-950/40 active:scale-95 disabled:opacity-50 transition-all"
            >
              <Save className="w-4 h-4 stroke-[2.5]" />
              <span>{isSaving ? 'Saving Changes...' : 'Confirm & Save Information'}</span>
            </button>
          </div>
        </form>
      </div>
    </div>
  );
};
