import React, { useState } from 'react';
import { useAuth } from '../context/AuthContext';
import { useToast } from '../context/ToastContext';
import {
  Droplets,
  Lock,
  Mail,
  Phone,
  ShieldCheck,
  ArrowRight,
  Loader2,
  UserCheck,
  CheckCircle2,
  Sparkles,
  Building,
  KeyRound,
  HardHat,
  Calculator,
  Briefcase,
  Home,
} from 'lucide-react';
export const AuthScreen: React.FC<{ onSuccess: () => void }> = ({ onSuccess }) => {
  const { loginStaff, loginCustomer, requestCustomerOtp } = useAuth();
  const { showToast } = useToast();

  const [authMode, setAuthMode] = useState<'staff' | 'customer'>('staff');

  // Staff state
  const [staffEmail, setStaffEmail] = useState('');
  const [staffPassword, setStaffPassword] = useState('');

  // Customer state
  const [customerPhone, setCustomerPhone] = useState('');
  const [otpSent, setOtpSent] = useState(false);
  const [otpCode, setOtpCode] = useState('');

  const [loading, setLoading] = useState(false);
  const [error, setError] = useState<string | null>(null);

  // Staff Login Submit
  const handleStaffSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    setLoading(true);
    setError(null);

    try {
      await loginStaff(staffEmail, staffPassword);
      showToast('success', 'Welcome Back!', `Signed in as staff user.`);
      onSuccess();
    } catch (err: any) {
      setError(err.response?.data?.message || 'Invalid credentials. Please verify your email and password.');
    } finally {
      setLoading(false);
    }
  };

  // Customer Login Submit
  const handleCustomerSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!customerPhone) return;

    if (!otpSent) {
      setLoading(true);
      setError(null);
      try {
        await requestCustomerOtp(customerPhone);
        setOtpSent(true);
        showToast('info', 'Check your email', 'If your number is registered, a code was sent to your account email.');
      } catch (err: any) {
        setError(err.response?.data?.message || 'Unable to send a verification code. Please try again.');
      } finally {
        setLoading(false);
      }
      return;
    }

    setLoading(true);
    setError(null);

    try {
      await loginCustomer(customerPhone, otpCode);
      showToast('success', 'Customer Verified', 'Welcome to Sychar Water Customer Portal.');
      onSuccess();
    } catch (err: any) {
      setError(err.response?.data?.message || 'Failed to verify customer phone number.');
    } finally {
      setLoading(false);
    }
  };

  return (
    <div className="flex-1 flex flex-col justify-between p-5 bg-slate-950 overflow-y-auto">
      {/* Top Branding */}
      <div className="pt-6 text-center space-y-2.5">
        <div className="w-16 h-16 rounded-3xl bg-gradient-to-tr from-cyan-500 via-sky-500 to-blue-600 mx-auto flex items-center justify-center shadow-2xl shadow-cyan-900/50 ring-1 ring-white/20">
          <Droplets className="w-9 h-9 text-white stroke-[2.5]" />
        </div>
        <div>
          <h1 className="text-2xl font-black text-white tracking-tight">SYCHAR WATER</h1>
          <p className="text-xs text-cyan-400 font-bold tracking-wider uppercase mt-0.5">
            Utility Operations & Customer Portal
          </p>
        </div>
      </div>

      {/* Main Container */}
      <div className="max-w-md w-full mx-auto my-5 bg-slate-900/90 border border-slate-800 rounded-3xl p-5 shadow-2xl space-y-4">
        {/* Portal Switcher Tabs */}
        <div className="grid grid-cols-2 gap-1.5 p-1 rounded-2xl bg-slate-950 border border-slate-800 text-xs">
          <button
            type="button"
            onClick={() => {
              setAuthMode('staff');
              setError(null);
            }}
            className={`py-2.5 px-3 rounded-xl font-bold transition-all flex items-center justify-center space-x-1.5 ${
              authMode === 'staff'
                ? 'bg-cyan-500 text-slate-950 shadow-md shadow-cyan-950/40'
                : 'text-slate-400 hover:text-white'
            }`}
          >
            <Building className="w-4 h-4" />
            <span>Internal Staff</span>
          </button>

          <button
            type="button"
            onClick={() => {
              setAuthMode('customer');
              setError(null);
            }}
            className={`py-2.5 px-3 rounded-xl font-bold transition-all flex items-center justify-center space-x-1.5 ${
              authMode === 'customer'
                ? 'bg-cyan-500 text-slate-950 shadow-md shadow-cyan-950/40'
                : 'text-slate-400 hover:text-white'
            }`}
          >
            <Home className="w-4 h-4" />
            <span>Customer Portal</span>
          </button>
        </div>

        {error && (
          <div className="p-3 rounded-2xl bg-rose-950/60 border border-rose-800/80 text-rose-300 text-xs font-semibold">
            {error}
          </div>
        )}

        {/* 1. INTERNAL STAFF LOGIN FORM */}
        {authMode === 'staff' && (
          <div className="space-y-4 animate-in fade-in">
            <div className="text-xs text-slate-400">
              <span className="font-bold text-white block">Organizational Access</span>
              <p className="text-[11px] mt-0.5">Managers, Field Agents, Sales, and System Administrators</p>
            </div>

            <form onSubmit={handleStaffSubmit} className="space-y-3">
              <div>
                <label className="block text-xs font-semibold text-slate-300 mb-1">Company Email</label>
                <div className="relative">
                  <Mail className="w-4 h-4 text-slate-500 absolute left-3.5 top-1/2 -translate-y-1/2" />
                  <input
                    type="email"
                    value={staffEmail}
                    onChange={(e) => setStaffEmail(e.target.value)}
                    required
                    placeholder="officer@sycharsuppliers.com"
                    className="w-full pl-10 pr-3.5 py-2.5 rounded-2xl bg-slate-950 border border-slate-700 text-white text-xs focus:outline-none focus:border-cyan-400"
                  />
                </div>
              </div>

              <div>
                <label className="block text-xs font-semibold text-slate-300 mb-1">Password</label>
                <div className="relative">
                  <Lock className="w-4 h-4 text-slate-500 absolute left-3.5 top-1/2 -translate-y-1/2" />
                  <input
                    type="password"
                    value={staffPassword}
                    onChange={(e) => setStaffPassword(e.target.value)}
                    required
                    className="w-full pl-10 pr-3.5 py-2.5 rounded-2xl bg-slate-950 border border-slate-700 text-white text-xs focus:outline-none focus:border-cyan-400"
                  />
                </div>
              </div>

              <button
                type="submit"
                disabled={loading}
                className="w-full py-3.5 rounded-2xl bg-gradient-to-r from-cyan-500 via-sky-500 to-blue-500 hover:from-cyan-400 hover:to-blue-400 text-slate-950 font-black text-xs flex items-center justify-center space-x-2 shadow-lg shadow-cyan-950/40 active:scale-95 transition-all disabled:opacity-50"
              >
                {loading ? <Loader2 className="w-4 h-4 animate-spin" /> : <span>Sign In as Staff</span>}
              </button>
            </form>

          </div>
        )}

        {/* 2. CUSTOMER / RESIDENT LOGIN FORM */}
        {authMode === 'customer' && (
          <div className="space-y-4 animate-in fade-in">
            <div className="text-xs text-slate-400">
              <span className="font-bold text-white block">Customer Self-Service</span>
              <p className="text-[11px] mt-0.5">We’ll send a one-time code to the email on your resident account.</p>
            </div>

            <form onSubmit={handleCustomerSubmit} className="space-y-3">
              <div>
                <label className="block text-xs font-semibold text-slate-300 mb-1">
                  Mobile Phone Number
                </label>
                <div className="relative">
                  <Phone className="w-4 h-4 text-slate-500 absolute left-3.5 top-1/2 -translate-y-1/2" />
                  <input
                    type="tel"
                    value={customerPhone}
                    onChange={(e) => setCustomerPhone(e.target.value)}
                    required
                    placeholder="07XX XXX XXX or +254 7XX..."
                    className="w-full pl-10 pr-3.5 py-2.5 rounded-2xl bg-slate-950 border border-slate-700 text-white font-mono text-xs focus:outline-none focus:border-cyan-400"
                  />
                </div>
              </div>

              {otpSent && (
                <div className="p-3.5 rounded-2xl bg-slate-950 border border-cyan-800/50 space-y-2 animate-in zoom-in-95">
                  <div className="flex items-center justify-between text-xs">
                    <label className="font-bold text-white">6-Digit Email Code</label>
                  </div>
                  <div className="relative">
                    <KeyRound className="w-4 h-4 text-slate-500 absolute left-3.5 top-1/2 -translate-y-1/2" />
                    <input
                      type="text"
                      maxLength={6}
                      value={otpCode}
                      onChange={(e) => setOtpCode(e.target.value)}
                      required
                      autoComplete="one-time-code"
                      placeholder="Enter code"
                      className="w-full pl-10 pr-3.5 py-2.5 rounded-xl bg-slate-900 border border-slate-700 text-white font-mono text-center tracking-widest font-black text-base focus:outline-none focus:border-cyan-400"
                    />
                  </div>
                </div>
              )}

              <button
                type="submit"
                disabled={loading}
                className="w-full py-3.5 rounded-2xl bg-gradient-to-r from-emerald-500 via-emerald-400 to-teal-400 text-slate-950 font-black text-xs flex items-center justify-center space-x-2 shadow-lg shadow-emerald-950/40 active:scale-95 transition-all disabled:opacity-50"
              >
                {loading ? (
                  <Loader2 className="w-4 h-4 animate-spin" />
                ) : otpSent ? (
                  <span>Verify Code & Enter Customer Portal</span>
                ) : (
                  <span>Send Code to My Account Email</span>
                )}
              </button>
            </form>

          </div>
        )}
      </div>

      {/* Footer */}
      <div className="text-center text-[10px] text-slate-500 pb-2">
        <p>SycharSuppliers Water Billing & Utility Operations • 2026</p>
      </div>
    </div>
  );
};
