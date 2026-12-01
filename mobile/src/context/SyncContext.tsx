import React, { createContext, useContext, useState, useEffect } from 'react';
import { OfflineReading, SyncLog } from '../types';
import { storage } from '../services/storage';
import { api } from '../services/api';

interface SyncContextType {
  isOnline: boolean;
  isSimulatedOffline: boolean;
  toggleSimulatedOffline: () => void;
  pendingReadings: OfflineReading[];
  pendingCount: number;
  isSyncing: boolean;
  syncProgress: number;
  syncLogs: SyncLog[];
  addOfflineReading: (reading: Omit<OfflineReading, 'id' | 'timestamp' | 'status'>) => Promise<OfflineReading>;
  syncAllNow: () => Promise<{ success: boolean; message: string }>;
  removeReading: (id: string) => void;
  retryReading: (id: string) => Promise<void>;
}

const SyncContext = createContext<SyncContextType | undefined>(undefined);

export const SyncProvider: React.FC<{ children: React.ReactNode }> = ({ children }) => {
  const [browserOnline, setBrowserOnline] = useState<boolean>(navigator.onLine);
  const [isSimulatedOffline, setIsSimulatedOffline] = useState<boolean>(false);
  const [pendingReadings, setPendingReadings] = useState<OfflineReading[]>([]);
  const [isSyncing, setIsSyncing] = useState<boolean>(false);
  const [syncProgress, setSyncProgress] = useState<number>(0);
  const [syncLogs, setSyncLogs] = useState<SyncLog[]>([]);

  const isOnline = browserOnline && !isSimulatedOffline;

  // Load stored offline readings and logs on mount
  useEffect(() => {
    setPendingReadings(storage.getOfflineReadings());
    setSyncLogs(storage.getSyncLogs());

    const handleOnline = () => setBrowserOnline(true);
    const handleOffline = () => setBrowserOnline(false);

    window.addEventListener('online', handleOnline);
    window.addEventListener('offline', handleOffline);

    return () => {
      window.removeEventListener('online', handleOnline);
      window.removeEventListener('offline', handleOffline);
    };
  }, []);

  const toggleSimulatedOffline = () => {
    setIsSimulatedOffline((prev) => !prev);
  };

  const addOfflineReading = async (
    data: Omit<OfflineReading, 'id' | 'timestamp' | 'status'>
  ): Promise<OfflineReading> => {
    const newReading: OfflineReading = {
      ...data,
      id: 'read_' + Math.random().toString(36).substring(2, 9) + '_' + Date.now(),
      timestamp: Date.now(),
      status: 'pending',
    };

    storage.saveOfflineReading(newReading);
    const updated = storage.getOfflineReadings();
    setPendingReadings(updated);

    // If online, try auto-syncing in background
    if (isOnline) {
      setTimeout(() => {
        syncAllNow();
      }, 500);
    }

    return newReading;
  };

  const syncAllNow = async (): Promise<{ success: boolean; message: string }> => {
    const queue = storage.getOfflineReadings().filter((r) => r.status === 'pending' || r.status === 'failed');

    if (queue.length === 0) {
      return { success: true, message: 'No pending readings to sync.' };
    }

    if (!isOnline) {
      return { success: false, message: 'Device is offline. Connect to internet to sync.' };
    }

    setIsSyncing(true);
    setSyncProgress(10);

    try {
      // Mark all as syncing
      queue.forEach((item) => storage.updateOfflineReadingStatus(item.id, 'syncing'));
      setPendingReadings(storage.getOfflineReadings());
      setSyncProgress(40);

      // Call API bulk endpoint
      const result = await api.syncBulkReadings(queue);
      setSyncProgress(80);

      const failedItems: Array<{ index: number; error?: string }> = Array.isArray(result.failed)
        ? result.failed
        : [];
      if (!Array.isArray(result.failed)) {
        throw new Error('The server response did not include per-reading sync results.');
      }
      if (
        (typeof result.failed_count === 'number' && result.failed_count !== failedItems.length) ||
        (typeof result.synced_count === 'number' &&
          result.synced_count + failedItems.length !== queue.length)
      ) {
        throw new Error('The server returned inconsistent meter reading sync counts.');
      }
      const failedIndexes = new Map(failedItems.map((item) => [item.index, item.error || 'Server rejected this reading.']));

      queue.forEach((item, index) => {
        const error = failedIndexes.get(index);
        storage.updateOfflineReadingStatus(item.id, error ? 'failed' : 'synced', error);
      });
      storage.clearSyncedReadings();
      setPendingReadings(storage.getOfflineReadings());

      const log: SyncLog = {
        id: 'sync_' + Date.now(),
        timestamp: new Date().toLocaleTimeString() + ', ' + new Date().toLocaleDateString(),
        readings_synced: queue.length - failedIndexes.size,
        status: failedIndexes.size ? (failedIndexes.size === queue.length ? 'failed' : 'partial') : 'success',
        details: failedIndexes.size
          ? `Uploaded ${queue.length - failedIndexes.size} of ${queue.length} reading(s); ${failedIndexes.size} need review.`
          : `Successfully uploaded ${queue.length} reading(s) to central database.`,
      };
      storage.addSyncLog(log);
      setSyncLogs(storage.getSyncLogs());
      setSyncProgress(100);

      return {
        success: failedIndexes.size === 0,
        message: failedIndexes.size
          ? `Uploaded ${queue.length - failedIndexes.size} reading(s); ${failedIndexes.size} failed and remain in the outbox.`
          : `Successfully synchronized ${queue.length} meter reading(s)!`,
      };
    } catch (err: any) {
      const errorMessage = err.response?.data?.message || err.message || 'The server could not save these readings.';
      queue.forEach((item) => storage.updateOfflineReadingStatus(item.id, 'failed', errorMessage));
      setPendingReadings(storage.getOfflineReadings());

      const log: SyncLog = {
        id: 'sync_' + Date.now(),
        timestamp: new Date().toLocaleTimeString() + ', ' + new Date().toLocaleDateString(),
        readings_synced: 0,
        status: 'failed',
        details: `Server rejected ${queue.length} reading(s): ${errorMessage}`,
      };
      storage.addSyncLog(log);
      setSyncLogs(storage.getSyncLogs());

      return {
        success: false,
        message: `Could not sync ${queue.length} reading(s): ${errorMessage}`,
      };
    } finally {
      setIsSyncing(false);
      setSyncProgress(0);
    }
  };

  const removeReading = (id: string) => {
    storage.removeOfflineReading(id);
    setPendingReadings(storage.getOfflineReadings());
  };

  const retryReading = async (id: string) => {
    storage.updateOfflineReadingStatus(id, 'pending');
    setPendingReadings(storage.getOfflineReadings());
    await syncAllNow();
  };

  return (
    <SyncContext.Provider
      value={{
        isOnline,
        isSimulatedOffline,
        toggleSimulatedOffline,
        pendingReadings,
        pendingCount: pendingReadings.filter((r) => r.status !== 'synced').length,
        isSyncing,
        syncProgress,
        syncLogs,
        addOfflineReading,
        syncAllNow,
        removeReading,
        retryReading,
      }}
    >
      {children}
    </SyncContext.Provider>
  );
};

export const useSync = () => {
  const context = useContext(SyncContext);
  if (!context) {
    throw new Error('useSync must be used within a SyncProvider');
  }
  return context;
};
