import React, { useEffect, useRef, useState } from 'react';
import { X, Smartphone, CheckCircle, ShieldCheck, Loader2 } from 'lucide-react';
import { api } from '../services/api';
import { useAuth } from '../context/AuthContext';
import { Account } from '../types';

interface MpesaModalProps {
  isOpen: boolean;
  onClose: () => void;
  defaultAmount?: number;
  accountId?: number;
  accountName?: string;
  accountNumber?: string;
  onSuccess: (receipt: any) => void;
}

export const MpesaModal: React.FC<MpesaModalProps> = ({
  isOpen,
  onClose,
  defaultAmount = 0,
  accountId,
  accountName = 'Resident Account',
  accountNumber = '—',
  onSuccess,
}) => {
  const { customer, isCustomer } = useAuth();
  const [phone, setPhone] = useState('');
  const [amount, setAmount] = useState(defaultAmount.toString());
  const [accounts, setAccounts] = useState<Account[]>([]);
  const [selectedAccountId, setSelectedAccountId] = useState<number | undefined>();
  const [accountsLoading, setAccountsLoading] = useState(false);
  const [status, setStatus] = useState<'idle' | 'pushing' | 'prompted' | 'success' | 'failed'>('idle');
  const [paymentId, setPaymentId] = useState<number | null>(null);
  const [paymentReference, setPaymentReference] = useState('');
  const [errorMessage, setErrorMessage] = useState('');
  const [confirmationError, setConfirmationError] = useState('');
  const onSuccessRef = useRef(onSuccess);
  const effectiveAccountId = accountId ?? selectedAccountId;
  const selectedAccount = accounts.find((account) => account.id === effectiveAccountId);
  const effectiveAccountName = accountId ? accountName : selectedAccount?.name ?? accountName;
  const effectiveAccountNumber = accountId
    ? accountNumber
    : selectedAccount?.account_number ?? accountNumber;

  useEffect(() => {
    onSuccessRef.current = onSuccess;
  }, [onSuccess]);

  useEffect(() => {
    if (isOpen) {
      setPhone(customer?.phone ?? '');
      setAmount(defaultAmount.toString());
      setSelectedAccountId(undefined);
      setStatus('idle');
      setPaymentId(null);
      setPaymentReference('');
      setErrorMessage('');
      setConfirmationError('');
    }
  }, [isOpen, defaultAmount, customer?.phone]);

  useEffect(() => {
    if (!isOpen || accountId || isCustomer) return;

    let active = true;
    setAccountsLoading(true);
    api.getMeters()
      .then((meters) => {
        if (!active) return;
        const uniqueAccounts = new Map<number, Account>();
        meters.forEach((meter) => {
          if (meter.account) uniqueAccounts.set(meter.account.id, meter.account);
        });
        setAccounts(Array.from(uniqueAccounts.values()));
      })
      .catch(() => {
        if (active) setErrorMessage('Could not load billing accounts from the server.');
      })
      .finally(() => {
        if (active) setAccountsLoading(false);
      });

    return () => {
      active = false;
    };
  }, [isOpen, accountId, isCustomer]);

  useEffect(() => {
    if (!isOpen || status !== 'prompted' || !paymentId) return;

    let active = true;
    let attempts = 0;
    let timeout: ReturnType<typeof setTimeout>;

    const checkPayment = async () => {
      try {
        const payment = await api.getPayment(paymentId);
        if (!active) return;

        if (payment?.status === 'completed') {
          setStatus('success');
          onSuccessRef.current({
            id: payment.id.toString(),
            ref: payment.transaction_id || payment.reference || '',
            amount: payment.amount,
            phone: payment.phone_number || phone,
            date: payment.payment_date,
            account: effectiveAccountName,
            accountNumber: effectiveAccountNumber,
          });
          return;
        }

        if (payment?.status === 'failed') {
          setStatus('failed');
          setErrorMessage('Safaricom did not complete this payment. You can try again.');
          return;
        }
      } catch {
        if (active) setConfirmationError('Payment status could not be refreshed. The server will still process the callback.');
      }

      attempts += 1;
      if (active && attempts < 24) timeout = setTimeout(checkPayment, 5000);
    };

    timeout = setTimeout(checkPayment, 5000);
    return () => {
      active = false;
      clearTimeout(timeout);
    };
  }, [isOpen, status, paymentId, phone, effectiveAccountName, effectiveAccountNumber]);

  if (!isOpen) return null;

  const handlePay = async (event: React.FormEvent) => {
    event.preventDefault();
    const paymentAmount = Number(amount);
    if (!effectiveAccountId) {
      setErrorMessage('No billing account is selected for this payment.');
      return;
    }
    if (!phone || !Number.isInteger(paymentAmount) || paymentAmount < 1) {
      setErrorMessage('Enter a valid phone number and whole-number amount.');
      return;
    }

    setStatus('pushing');
    setErrorMessage('');

    try {
      const response = await api.initiateMpesaStkPush(phone, paymentAmount, effectiveAccountId);
      const payment = response.data;
      setPaymentId(payment.id);
      setPaymentReference(payment.reference);
      setStatus('prompted');
    } catch (error: any) {
      setStatus('idle');
      setErrorMessage(error.response?.data?.message || 'Unable to start the M-Pesa payment. Please try again.');
    }
  };

  return (
    <div className="fixed inset-0 z-50 bg-slate-950/80 backdrop-blur-sm flex items-end sm:items-center justify-center p-0 sm:p-4 animate-in fade-in">
      <div className="w-full max-w-sm bg-slate-900 border border-slate-800 rounded-t-3xl sm:rounded-3xl p-5 shadow-2xl relative">
        <button
          onClick={onClose}
          className="absolute top-4 right-4 p-1.5 rounded-full bg-slate-800 text-slate-400 hover:text-white"
          aria-label="Close"
        >
          <X className="w-5 h-5" />
        </button>

        <div className="flex items-center space-x-3 mb-4">
          <div className="w-10 h-10 rounded-2xl bg-emerald-600 flex items-center justify-center shadow-lg shadow-emerald-900/40">
            <Smartphone className="w-6 h-6 text-white" />
          </div>
          <div>
            <h3 className="font-extrabold text-base text-white">M-Pesa Express (STK Push)</h3>
            <p className="text-xs text-emerald-400 font-medium">Payment confirmation by Safaricom</p>
          </div>
        </div>

        {(status === 'idle' || status === 'failed') && (
          <form onSubmit={handlePay} className="space-y-4">
            <div className="p-3 rounded-xl bg-slate-800/60 border border-slate-700/60">
              <div className="flex justify-between text-xs text-slate-400 mb-1">
                <span>Paying for account</span>
                <span className="font-semibold text-slate-200">{effectiveAccountNumber}</span>
              </div>
              <div className="text-xs font-semibold text-cyan-400 truncate">{effectiveAccountName}</div>
            </div>
            {!accountId && !isCustomer && (
              <div>
                <label className="block text-xs font-semibold text-slate-300 mb-1.5">Billing account</label>
                <select
                  value={selectedAccountId ?? ''}
                  onChange={(event) => setSelectedAccountId(event.target.value ? Number(event.target.value) : undefined)}
                  disabled={accountsLoading}
                  className="w-full px-3.5 py-2.5 rounded-xl bg-slate-950 border border-slate-700 text-white text-sm focus:outline-none focus:border-emerald-500"
                  required
                >
                  <option value="">{accountsLoading ? 'Loading accounts…' : 'Select an account'}</option>
                  {accounts.map((account) => (
                    <option key={account.id} value={account.id}>
                      {account.account_number} — {account.name}
                    </option>
                  ))}
                </select>
              </div>
            )}
            {!effectiveAccountId && isCustomer && (
              <p className="text-xs text-amber-300">No billing account is linked to your resident profile.</p>
            )}
            {errorMessage && <p className="text-xs text-rose-300">{errorMessage}</p>}

            <div>
              <label className="block text-xs font-semibold text-slate-300 mb-1.5">M-Pesa mobile number</label>
              <input
                type="tel"
                value={phone}
                onChange={(event) => setPhone(event.target.value)}
                placeholder="07XX XXX XXX or 2547XX..."
                required
                className="w-full px-3.5 py-2.5 rounded-xl bg-slate-950 border border-slate-700 text-white text-sm font-mono focus:outline-none focus:border-emerald-500"
              />
            </div>

            <div>
              <label className="block text-xs font-semibold text-slate-300 mb-1.5">Amount (KES)</label>
              <div className="relative">
                <span className="absolute left-3.5 top-1/2 -translate-y-1/2 text-xs font-bold text-slate-400">KES</span>
                <input
                  type="number"
                  min="1"
                  step="1"
                  value={amount}
                  onChange={(event) => setAmount(event.target.value)}
                  required
                  className="w-full pl-12 pr-3.5 py-2.5 rounded-xl bg-slate-950 border border-slate-700 text-white font-bold text-base focus:outline-none focus:border-emerald-500"
                />
              </div>
            </div>

            <button
              type="submit"
              disabled={!effectiveAccountId || accountsLoading}
              className="w-full py-3 rounded-xl bg-emerald-500 hover:bg-emerald-400 text-slate-950 font-extrabold text-sm flex items-center justify-center space-x-2 shadow-lg shadow-emerald-500/25 disabled:opacity-50"
            >
              <span>Send M-Pesa STK prompt</span>
            </button>
            <div className="flex items-center justify-center space-x-1.5 text-[11px] text-slate-500">
              <ShieldCheck className="w-3.5 h-3.5 text-emerald-400" />
              <span>Safaricom Daraja payment gateway</span>
            </div>
          </form>
        )}

        {status === 'pushing' && (
          <div className="py-8 flex flex-col items-center text-center space-y-3">
            <Loader2 className="w-10 h-10 text-emerald-400 animate-spin" />
            <h4 className="font-bold text-white text-sm">Contacting Safaricom…</h4>
            <p className="text-xs text-slate-400">Requesting a secure STK prompt for {phone}.</p>
          </div>
        )}

        {status === 'prompted' && (
          <div className="py-6 flex flex-col items-center text-center space-y-3">
            <Smartphone className="w-12 h-12 text-emerald-400" />
            <h4 className="font-extrabold text-white text-base">Check your phone</h4>
            <p className="text-xs text-slate-300">
              Approve the M-Pesa prompt for KES {Number(amount).toLocaleString()} on {phone}.
            </p>
            <p className="text-[11px] text-slate-400">Payment is pending Safaricom confirmation.</p>
            {paymentReference && <p className="text-[10px] text-slate-500 font-mono">{paymentReference}</p>}
            {confirmationError && <p className="text-[11px] text-amber-300">{confirmationError}</p>}
          </div>
        )}

        {status === 'success' && (
          <div className="py-6 flex flex-col items-center text-center space-y-3">
            <CheckCircle className="w-14 h-14 text-emerald-400" />
            <h4 className="font-extrabold text-white text-lg">Payment confirmed</h4>
            <p className="text-xs text-slate-300">Safaricom confirmed KES {Number(amount).toLocaleString()}.</p>
            <button onClick={onClose} className="text-xs font-bold text-cyan-400">Close</button>
          </div>
        )}
      </div>
    </div>
  );
};
