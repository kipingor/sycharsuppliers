import React from 'react';
import { MessageSquare } from 'lucide-react';

export const CommunicationsScreen: React.FC = () => (
  <div className="flex-1 flex items-center justify-center px-6 py-12">
    <div className="max-w-sm text-center space-y-3">
      <MessageSquare className="w-10 h-10 text-slate-500 mx-auto" />
      <h2 className="text-sm font-bold text-white">Staff communications are unavailable</h2>
      <p className="text-xs text-slate-400">
        The web app does not currently expose an announcements or chat API. Messages cannot be sent or received here.
      </p>
    </div>
  </div>
);
