import React from 'react';
import { useAuth } from '../context/AuthContext';
import { LogOut, X } from 'lucide-react';

interface QuickRoleSwitcherProps {
  isOpen: boolean;
  onClose: () => void;
}

export const QuickRoleSwitcher: React.FC<QuickRoleSwitcherProps> = ({ isOpen, onClose }) => {
  const { activeRole, user, customer, logout } = useAuth();

  if (!isOpen) return null;

  const currentUser = customer ?? user;

  return (
    <div className="fixed inset-0 z-50 bg-slate-950/85 backdrop-blur-md flex items-end sm:items-center justify-center p-0 sm:p-4 animate-in fade-in">
      <div className="w-full max-w-md bg-slate-900 border border-slate-800 rounded-t-3xl sm:rounded-3xl p-5 shadow-2xl relative">
        <button
          onClick={onClose}
          className="absolute top-4 right-4 p-2 rounded-full bg-slate-800 text-slate-400 hover:text-white"
          aria-label="Close"
        >
          <X className="w-4 h-4" />
        </button>
        <h3 className="font-black text-base text-white">Signed-in account</h3>
        <p className="text-xs text-slate-400 mt-1">
          {currentUser?.name} · {activeRole.replace('_', ' ')}
        </p>
        <p className="text-xs text-slate-500 mt-3">
          To change accounts, sign out and authenticate with the other account.
        </p>
        <button
          onClick={async () => {
            try {
              await logout();
            } catch {
              alert('You have been signed out on this device, but the server could not revoke the session.');
            } finally {
              onClose();
            }
          }}
          className="w-full mt-5 py-3 rounded-xl bg-slate-800 hover:bg-slate-700 text-white text-xs font-bold flex items-center justify-center space-x-2"
        >
          <LogOut className="w-4 h-4 text-rose-400" />
          <span>Sign out</span>
        </button>
      </div>
    </div>
  );
};
