import React from 'react';
import { useAuth } from '../context/AuthContext';
import {
  LayoutDashboard,
  Gauge,
  PlusCircle,
  FileText,
  CreditCard,
  Users,
  Menu,
  Droplet,
  Smartphone,
  ListPlus,
  Activity,
  UserCheck,
} from 'lucide-react';

export type TabType =
  | 'dashboard'
  | 'meters'
  | 'record'
  | 'bulk'
  | 'bills'
  | 'payments'
  | 'residents'
  | 'more';

interface BottomNavProps {
  currentTab: TabType;
  onSelectTab: (tab: TabType) => void;
}

export const BottomNav: React.FC<BottomNavProps> = ({ currentTab, onSelectTab }) => {
  const { activeRole, isCustomer } = useAuth();

  // If active user is a customer, customer portal has its own layout, but we can also display customer tabs
  if (isCustomer) {
    return null; // CustomerPortalScreen manages its own focused customer tabs
  }

  // Customize tabs based on organizational role
  const getTabs = () => {
    switch (activeRole) {
      case 'field_agent':
        return [
          { id: 'dashboard', label: 'Overview', icon: LayoutDashboard },
          { id: 'meters', label: 'Meters', icon: Gauge },
          { id: 'record', label: 'Record', icon: PlusCircle, isPrimary: true },
          { id: 'bulk', label: 'Route Walk', icon: ListPlus },
          { id: 'more', label: 'More', icon: Menu },
        ];

      case 'sales':
        return [
          { id: 'dashboard', label: 'Overview', icon: LayoutDashboard },
          { id: 'residents', label: 'Residents', icon: Users },
          { id: 'bills', label: 'Invoices', icon: FileText },
          { id: 'payments', label: 'Payments', icon: CreditCard },
          { id: 'more', label: 'More', icon: Menu },
        ];

      case 'manager':
        return [
          { id: 'dashboard', label: 'Operations', icon: Activity },
          { id: 'meters', label: 'Meters', icon: Gauge },
          { id: 'bills', label: 'Billings', icon: FileText },
          { id: 'residents', label: 'Accounts', icon: Users },
          { id: 'more', label: 'More', icon: Menu },
        ];

      case 'admin':
      default:
        return [
          { id: 'dashboard', label: 'Overview', icon: LayoutDashboard },
          { id: 'meters', label: 'Meters', icon: Gauge },
          { id: 'record', label: 'Record', icon: PlusCircle, isPrimary: true },
          { id: 'bills', label: 'Bills', icon: FileText },
          { id: 'more', label: 'More', icon: Menu },
        ];
    }
  };

  const tabs = getTabs();

  return (
    <nav className="bg-slate-950/95 backdrop-blur-xl border-t border-slate-800/80 px-2 py-2 pb-safe sticky bottom-0 z-30 select-none">
      <div className="flex items-center justify-around max-w-md mx-auto">
        {tabs.map((tab) => {
          const Icon = tab.icon;
          const isActive = currentTab === tab.id;

          if (tab.isPrimary) {
            return (
              <button
                key={tab.id}
                onClick={() => onSelectTab(tab.id as TabType)}
                className="relative -top-3.5 flex flex-col items-center group focus:outline-none"
              >
                <div
                  className={`w-13 h-13 rounded-full flex items-center justify-center shadow-xl transition-all duration-200 active:scale-95 ${
                    isActive
                      ? 'bg-gradient-to-tr from-cyan-400 via-sky-500 to-blue-600 text-slate-950 shadow-cyan-500/50 ring-4 ring-slate-950'
                      : 'bg-gradient-to-tr from-cyan-500 via-sky-500 to-blue-600 text-slate-950 shadow-cyan-900/50 ring-4 ring-slate-950'
                  }`}
                >
                  <Icon className="w-6 h-6 stroke-[2.8]" />
                </div>
                <span className="text-[10px] font-black text-cyan-400 mt-0.5 tracking-tight">{tab.label}</span>
              </button>
            );
          }

          return (
            <button
              key={tab.id}
              onClick={() => onSelectTab(tab.id as TabType)}
              className={`flex flex-col items-center justify-center py-1 px-3 rounded-2xl transition-all active:scale-95 ${
                isActive ? 'text-cyan-400 font-black' : 'text-slate-400 hover:text-slate-200'
              }`}
            >
              <div className="relative">
                <Icon className={`w-5 h-5 transition-transform ${isActive ? 'scale-110 stroke-[2.5]' : ''}`} />
                {isActive && (
                  <span className="absolute -bottom-1 left-1/2 -translate-x-1/2 w-1.5 h-1.5 rounded-full bg-cyan-400"></span>
                )}
              </div>
              <span className="text-[10px] mt-1 font-semibold">{tab.label}</span>
            </button>
          );
        })}
      </div>
    </nav>
  );
};
