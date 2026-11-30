import React from 'react';

interface BadgeProps {
  status: string;
  className?: string;
}

export const Badge: React.FC<BadgeProps> = ({ status, className = '' }) => {
  const getStyle = () => {
    switch (status.toLowerCase()) {
      case 'active':
      case 'paid':
      case 'reconciled':
      case 'completed':
      case 'synced':
        return 'bg-emerald-500/15 text-emerald-400 border-emerald-500/30';
      case 'pending':
      case 'partially_paid':
      case 'syncing':
        return 'bg-amber-500/15 text-amber-400 border-amber-500/30';
      case 'overdue':
      case 'faulty':
      case 'failed':
      case 'voided':
        return 'bg-rose-500/15 text-rose-400 border-rose-500/30';
      case 'inactive':
      case 'replaced':
      case 'closed':
        return 'bg-slate-700/50 text-slate-400 border-slate-600/40';
      default:
        return 'bg-cyan-500/15 text-cyan-400 border-cyan-500/30';
    }
  };

  const formatText = (text: string) => {
    return text.replace(/_/g, ' ').toUpperCase();
  };

  return (
    <span
      className={`inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold border ${getStyle()} ${className}`}
    >
      <span className="w-1.5 h-1.5 rounded-full bg-current mr-1.5 opacity-80"></span>
      {formatText(status)}
    </span>
  );
};
