import React, { useState } from 'react';
import { useAuth } from './context/AuthContext';
import { Header } from './components/Header';
import { BottomNav, TabType } from './components/BottomNav';
import { OfflineBanner } from './components/OfflineBanner';
import { DashboardScreen } from './screens/DashboardScreen';
import { MetersScreen } from './screens/MetersScreen';
import { MeterDetailScreen } from './screens/MeterDetailScreen';
import { RecordReadingScreen } from './screens/RecordReadingScreen';
import { BulkReadingScreen } from './screens/BulkReadingScreen';
import { BillsScreen } from './screens/BillsScreen';
import { PaymentsScreen } from './screens/PaymentsScreen';
import { ResidentsScreen } from './screens/ResidentsScreen';
import { SyncScreen } from './screens/SyncScreen';
import { CommunicationsScreen } from './screens/CommunicationsScreen';
import { SettingsScreen } from './screens/SettingsScreen';
import { AuthScreen } from './screens/AuthScreen';
import { CustomerPortalScreen } from './screens/CustomerPortalScreen';
import { CustomerOnboardingModal } from './components/CustomerOnboardingModal';
import { MpesaModal } from './components/MpesaModal';
import { ReceiptModal } from './components/ReceiptModal';
import { StatementModal } from './components/StatementModal';
import { QuickRoleSwitcher } from './components/QuickRoleSwitcher';
import { QRScannerModal } from './components/QRScannerModal';
import { Meter, Bill } from './types';
import { api } from './services/api';
import {
  RefreshCw,
  MessageSquare,
  Users,
  CreditCard,
  ListPlus,
  Settings,
  QrCode,
  UserCheck,
  ArrowLeft,
} from 'lucide-react';

export const App: React.FC = () => {
  const { isAuthenticated, isCustomer, customer, showOnboarding, setShowOnboarding, logout } = useAuth();
  const [currentTab, setCurrentTab] = useState<TabType>('dashboard');
  const [selectedMeter, setSelectedMeter] = useState<Meter | null>(null);
  const [selectedBill, setSelectedBill] = useState<Bill | null>(null);
  const [selectedReceipt, setSelectedReceipt] = useState<any | null>(null);

  // Modals
  const [isRoleSwitcherOpen, setIsRoleSwitcherOpen] = useState(false);
  const [isMpesaOpen, setIsMpesaOpen] = useState(false);
  const [isStatementOpen, setIsStatementOpen] = useState(false);
  const [isReceiptOpen, setIsReceiptOpen] = useState(false);
  const [isScannerOpen, setIsScannerOpen] = useState(false);
  const [isCustomerProfileModalOpen, setIsCustomerProfileModalOpen] = useState(false);

  const [allMeters, setAllMeters] = useState<Meter[]>([]);
  const [mpesaAmount, setMpesaAmount] = useState(2450);

  // Auth toggle
  const [showAuthScreen, setShowAuthScreen] = useState(false);

  React.useEffect(() => {
    if (!isAuthenticated || isCustomer) return;

    let active = true;
    api.getMeters()
      .then((res) => {
        if (active) setAllMeters(res);
      })
      .catch(() => {
        if (active) setAllMeters([]);
      });

    return () => {
      active = false;
    };
  }, [isAuthenticated, isCustomer]);

  if (showAuthScreen || !isAuthenticated) {
    return <AuthScreen onSuccess={() => setShowAuthScreen(false)} />;
  }

  const handleSelectMeter = (meter: Meter) => {
    setSelectedMeter(meter);
    setCurrentTab('meters');
  };

  const handleRecordReadingForMeter = (meter: Meter) => {
    setSelectedMeter(meter);
    setCurrentTab('record');
  };

  const handleOpenMpesaForBill = (bill: Bill) => {
    setSelectedBill(bill);
    setMpesaAmount(bill.amount_due);
    setIsMpesaOpen(true);
  };

  const handleOpenStatement = (bill: Bill) => {
    setSelectedBill(bill);
    setIsStatementOpen(true);
  };

  // Dedicated Customer Portal Rendering
  if (isCustomer) {
    return (
      <div className="flex-1 flex flex-col bg-slate-950 text-slate-100 max-w-md mx-auto w-full h-full relative overflow-hidden shadow-2xl border-x border-slate-900/80">
        <Header
          onOpenRoleSwitcher={() => setIsRoleSwitcherOpen(true)}
          onOpenSync={() => {}}
          onOpenSettings={() => setIsCustomerProfileModalOpen(true)}
        />

        <CustomerPortalScreen
          onOpenMpesaForBill={handleOpenMpesaForBill}
          onOpenStatement={handleOpenStatement}
          onOpenReceipt={(r) => {
            setSelectedReceipt(r);
            setIsReceiptOpen(true);
          }}
          onOpenEditProfile={() => setIsCustomerProfileModalOpen(true)}
          onLogout={async () => {
            try {
              await logout();
            } catch {
              alert('You have been signed out on this device, but the server could not revoke the session.');
            }
            setShowAuthScreen(true);
          }}
        />

        {/* Customer Information Confirmation / Amendment Modal */}
        <CustomerOnboardingModal
          isOpen={showOnboarding || isCustomerProfileModalOpen}
          isFirstLogin={showOnboarding}
          onClose={() => {
            setShowOnboarding(false);
            setIsCustomerProfileModalOpen(false);
          }}
        />

        {/* Role Switcher */}
        <QuickRoleSwitcher
          isOpen={isRoleSwitcherOpen}
          onClose={() => setIsRoleSwitcherOpen(false)}
        />

        {/* M-Pesa STK Push Modal */}
        <MpesaModal
          isOpen={isMpesaOpen}
          onClose={() => setIsMpesaOpen(false)}
          defaultAmount={mpesaAmount}
          accountId={selectedBill?.account_id ?? customer?.account_id}
          accountName={selectedBill?.account?.name ?? customer?.name ?? 'Your Water Account'}
          accountNumber={selectedBill?.account?.account_number ?? customer?.account_number ?? '—'}
          onSuccess={(receipt) => {
            setSelectedReceipt(receipt);
            setIsReceiptOpen(true);
          }}
        />

        {/* Receipt Modal */}
        <ReceiptModal
          isOpen={isReceiptOpen}
          onClose={() => setIsReceiptOpen(false)}
          receipt={selectedReceipt}
        />

        {/* Itemized Billing Statement Modal */}
        <StatementModal
          isOpen={isStatementOpen}
          onClose={() => setIsStatementOpen(false)}
          bill={selectedBill}
          onPayMpesa={(bill) => {
            setSelectedBill(bill);
            setMpesaAmount(bill.amount_due);
            setIsMpesaOpen(true);
          }}
        />
      </div>
    );
  }

  // Internal Org Rendering (Managers, Field Agents, Sales, Admin)
  const renderInternalScreen = () => {
    switch (currentTab) {
      case 'dashboard':
        return (
          <DashboardScreen
            onNavigate={(tab) => setCurrentTab(tab)}
            onOpenMpesa={() => {
              setSelectedBill(null);
              setMpesaAmount(0);
              setIsMpesaOpen(true);
            }}
            onOpenSync={() => setCurrentTab('more')}
            onSelectMeter={(id) => setCurrentTab('meters')}
            onOpenScanner={() => setIsScannerOpen(true)}
          />
        );

      case 'meters':
        if (selectedMeter) {
          return (
            <MeterDetailScreen
              meter={selectedMeter}
              onBack={() => setSelectedMeter(null)}
              onRecordReading={(m) => {
                setSelectedMeter(m);
                setCurrentTab('record');
              }}
            />
          );
        }
        return (
          <MetersScreen
            onSelectMeter={handleSelectMeter}
            onRecordReadingForMeter={handleRecordReadingForMeter}
          />
        );

      case 'record':
        return (
          <RecordReadingScreen
            initialMeter={selectedMeter}
            onSuccess={() => {
              setSelectedMeter(null);
              setCurrentTab('dashboard');
            }}
          />
        );

      case 'bulk':
        return <BulkReadingScreen onSuccess={() => setCurrentTab('dashboard')} />;

      case 'bills':
        return (
          <BillsScreen
            onOpenStatement={handleOpenStatement}
            onOpenMpesaForBill={handleOpenMpesaForBill}
          />
        );

      case 'payments':
        return (
          <PaymentsScreen
            onOpenMpesa={() => {
              setSelectedBill(null);
              setMpesaAmount(0);
              setIsMpesaOpen(true);
            }}
            onOpenReceipt={(r) => {
              setSelectedReceipt(r);
              setIsReceiptOpen(true);
            }}
          />
        );

      case 'residents':
        return <ResidentsScreen />;

      case 'more':
        return (
          <MoreMenuScreen
            onSelectOption={(tab) => setCurrentTab(tab)}
            onOpenRoleSwitcher={() => setIsRoleSwitcherOpen(true)}
            onOpenScanner={() => setIsScannerOpen(true)}
            onLogout={() => setShowAuthScreen(true)}
          />
        );

      default:
        return (
          <DashboardScreen
            onNavigate={(tab) => setCurrentTab(tab)}
            onOpenMpesa={() => setIsMpesaOpen(true)}
            onOpenSync={() => setCurrentTab('more')}
            onSelectMeter={(id) => setCurrentTab('meters')}
          />
        );
    }
  };

  return (
    <div className="flex-1 flex flex-col bg-slate-950 text-slate-100 max-w-md mx-auto w-full h-full relative overflow-hidden shadow-2xl border-x border-slate-900/80">
      {/* App Header */}
      <Header
        onOpenRoleSwitcher={() => setIsRoleSwitcherOpen(true)}
        onOpenSync={() => setCurrentTab('more')}
        onOpenSettings={() => setCurrentTab('more')}
      />

      {/* Offline Alert Banner */}
      <OfflineBanner onOpenSync={() => setCurrentTab('more')} />

      {/* Active Screen View */}
      {renderInternalScreen()}

      {/* Native Bottom Navigation Bar */}
      <BottomNav currentTab={currentTab} onSelectTab={(tab) => setCurrentTab(tab)} />

      {/* Quick Role Switcher Modal */}
      <QuickRoleSwitcher
        isOpen={isRoleSwitcherOpen}
        onClose={() => setIsRoleSwitcherOpen(false)}
      />

      {/* QR Scanner Modal */}
      <QRScannerModal
        isOpen={isScannerOpen}
        onClose={() => setIsScannerOpen(false)}
        meters={allMeters}
        onScanSuccess={(scanned) => {
          setSelectedMeter(scanned);
          setCurrentTab('record');
        }}
      />

      {/* M-Pesa STK Push Modal */}
      <MpesaModal
        isOpen={isMpesaOpen}
        onClose={() => setIsMpesaOpen(false)}
        defaultAmount={mpesaAmount}
        accountId={selectedBill?.account_id}
        accountName={selectedBill?.account?.name ?? selectedBill?.meter?.resident?.name ?? 'Resident Account'}
        accountNumber={selectedBill?.account?.account_number ?? '—'}
        onSuccess={(receipt) => {
          setSelectedReceipt(receipt);
          setIsReceiptOpen(true);
        }}
      />

      {/* Receipt Modal */}
      <ReceiptModal
        isOpen={isReceiptOpen}
        onClose={() => setIsReceiptOpen(false)}
        receipt={selectedReceipt}
      />

      {/* Itemized Billing Statement Modal */}
      <StatementModal
        isOpen={isStatementOpen}
        onClose={() => setIsStatementOpen(false)}
        bill={selectedBill}
        onPayMpesa={(bill) => {
          setSelectedBill(bill);
          setMpesaAmount(bill.amount_due);
          setIsMpesaOpen(true);
        }}
      />
    </div>
  );
};

// Polished "More" Hub Screen for Internal Staff
const MoreMenuScreen: React.FC<{
  onSelectOption: (tab: TabType) => void;
  onOpenRoleSwitcher: () => void;
  onOpenScanner: () => void;
  onLogout: () => void;
}> = ({ onSelectOption, onOpenRoleSwitcher, onOpenScanner, onLogout }) => {
  const [subView, setSubView] = useState<'hub' | 'sync' | 'comms' | 'settings'>('hub');

  if (subView === 'sync') {
    return (
      <div className="flex-1 flex flex-col">
        <div className="px-4 pt-3 pb-1">
          <button
            onClick={() => setSubView('hub')}
            className="flex items-center space-x-1.5 text-xs font-bold text-cyan-400 hover:text-white"
          >
            <ArrowLeft className="w-4 h-4" />
            <span>Back to More Hub</span>
          </button>
        </div>
        <SyncScreen />
      </div>
    );
  }

  if (subView === 'comms') {
    return (
      <div className="flex-1 flex flex-col">
        <div className="px-4 pt-3 pb-1">
          <button
            onClick={() => setSubView('hub')}
            className="flex items-center space-x-1.5 text-xs font-bold text-cyan-400 hover:text-white"
          >
            <ArrowLeft className="w-4 h-4" />
            <span>Back to More Hub</span>
          </button>
        </div>
        <CommunicationsScreen />
      </div>
    );
  }

  if (subView === 'settings') {
    return (
      <div className="flex-1 flex flex-col">
        <div className="px-4 pt-3 pb-1">
          <button
            onClick={() => setSubView('hub')}
            className="flex items-center space-x-1.5 text-xs font-bold text-cyan-400 hover:text-white"
          >
            <ArrowLeft className="w-4 h-4" />
            <span>Back to More Hub</span>
          </button>
        </div>
        <SettingsScreen onLogout={onLogout} />
      </div>
    );
  }

  const menuItems = [
    {
      id: 'sync',
      title: 'Offline Sync Outbox',
      subtitle: 'View queue, retry failed uploads',
      icon: RefreshCw,
      color: 'from-cyan-500 to-blue-500',
      action: () => setSubView('sync'),
    },
    {
      id: 'comms',
      title: 'Staff Communications',
      subtitle: 'Maintenance alerts & internal chat',
      icon: MessageSquare,
      color: 'from-blue-600 to-indigo-600',
      action: () => setSubView('comms'),
    },
    {
      id: 'residents',
      title: 'Residents Directory',
      subtitle: '1-tap WhatsApp, phone calls & balances',
      icon: Users,
      color: 'from-emerald-500 to-teal-500',
      action: () => onSelectOption('residents'),
    },
    {
      id: 'payments',
      title: 'Payment Ledger',
      subtitle: 'M-Pesa STK Push & official receipts',
      icon: CreditCard,
      color: 'from-amber-500 to-orange-500',
      action: () => onSelectOption('payments'),
    },
    {
      id: 'bulk',
      title: 'Route Walk Mode',
      subtitle: 'Sequential meter reading for officers',
      icon: ListPlus,
      color: 'from-purple-500 to-indigo-500',
      action: () => onSelectOption('bulk'),
    },
    {
      id: 'scanner',
      title: 'QR / Barcode Scanner',
      subtitle: 'Scan water meter identification codes',
      icon: QrCode,
      color: 'from-teal-500 to-cyan-500',
      action: onOpenScanner,
    },
    {
      id: 'role',
      title: 'Switch User Role',
      subtitle: 'Experience Field, Admin, Finance, Resident',
      icon: UserCheck,
      color: 'from-pink-500 to-rose-500',
      action: onOpenRoleSwitcher,
    },
    {
      id: 'settings',
      title: 'System Settings',
      subtitle: 'Server endpoint URL & cache reset',
      icon: Settings,
      color: 'from-slate-600 to-slate-700',
      action: () => setSubView('settings'),
    },
  ];

  return (
    <div className="flex-1 overflow-y-auto px-4 py-4 space-y-4 pb-24">
      <div>
        <h2 className="text-xl font-black text-white">More Modules</h2>
        <p className="text-xs text-slate-400">Complete suite of utility operations tools</p>
      </div>

      <div className="grid grid-cols-2 gap-3">
        {menuItems.map((item) => {
          const Icon = item.icon;
          return (
            <button
              key={item.id}
              onClick={item.action}
              className="p-4 rounded-3xl bg-slate-900/90 border border-slate-800/90 text-left hover:border-slate-700 shadow-lg active:scale-95 transition-all flex flex-col justify-between"
            >
              <div
                className={`w-10 h-10 rounded-2xl bg-gradient-to-tr ${item.color} flex items-center justify-center text-white mb-3 shadow-md`}
              >
                <Icon className="w-5 h-5 stroke-[2.2]" />
              </div>
              <div>
                <p className="font-extrabold text-sm text-white">{item.title}</p>
                <p className="text-[10px] text-slate-400 mt-0.5 line-clamp-1 leading-snug">
                  {item.subtitle}
                </p>
              </div>
            </button>
          );
        })}
      </div>
    </div>
  );
};
