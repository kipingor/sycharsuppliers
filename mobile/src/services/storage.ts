import { OfflineReading, Meter, Resident, SyncLog, CustomerProfile } from '../types';

const STORAGE_KEYS = {
  OFFLINE_READINGS: 'sychar_offline_readings_v1',
  CACHED_METERS: 'sychar_cached_meters_v1',
  CACHED_CUSTOMER_METERS_PREFIX: 'sychar_cached_customer_meters_',
  CACHED_RESIDENTS: 'sychar_cached_residents_v1',
  AUTH_TOKEN: 'sychar_auth_token_v1',
  AUTH_USER: 'sychar_auth_user_v1',
  CUSTOMER_PROFILE: 'sychar_customer_profile_v1',
  SYNC_LOGS: 'sychar_sync_logs_v1',
  SERVER_URL: 'sychar_server_url_v1',
  ACTIVE_ROLE: 'sychar_active_role_v1',
};

export const storage = {
  // Offline Readings Queue
  getOfflineReadings(): OfflineReading[] {
    try {
      const data = localStorage.getItem(STORAGE_KEYS.OFFLINE_READINGS);
      return data ? JSON.parse(data) : [];
    } catch (e) {
      console.error('Failed to read offline readings', e);
      return [];
    }
  },

  saveOfflineReading(reading: OfflineReading): void {
    const readings = this.getOfflineReadings();
    readings.unshift(reading);
    localStorage.setItem(STORAGE_KEYS.OFFLINE_READINGS, JSON.stringify(readings));
  },

  removeOfflineReading(id: string): void {
    const readings = this.getOfflineReadings().filter((r) => r.id !== id);
    localStorage.setItem(STORAGE_KEYS.OFFLINE_READINGS, JSON.stringify(readings));
  },

  updateOfflineReadingStatus(id: string, status: OfflineReading['status'], errorMessage?: string): void {
    const readings = this.getOfflineReadings().map((r) => {
      if (r.id === id) {
        return { ...r, status, error_message: errorMessage };
      }
      return r;
    });
    localStorage.setItem(STORAGE_KEYS.OFFLINE_READINGS, JSON.stringify(readings));
  },

  clearSyncedReadings(): void {
    const readings = this.getOfflineReadings().filter((r) => r.status !== 'synced');
    localStorage.setItem(STORAGE_KEYS.OFFLINE_READINGS, JSON.stringify(readings));
  },

  // Cached Meters
  getCachedMeters(isCustomer = false, customerId?: number): Meter[] {
    try {
      if (isCustomer && !customerId) return [];
      const key = isCustomer
        ? `${STORAGE_KEYS.CACHED_CUSTOMER_METERS_PREFIX}${customerId}`
        : STORAGE_KEYS.CACHED_METERS;
      const data = localStorage.getItem(key);
      return data ? JSON.parse(data) : [];
    } catch {
      return [];
    }
  },

  setCachedMeters(meters: Meter[], isCustomer = false, customerId?: number): void {
    if (isCustomer && !customerId) return;
    const key = isCustomer
      ? `${STORAGE_KEYS.CACHED_CUSTOMER_METERS_PREFIX}${customerId}`
      : STORAGE_KEYS.CACHED_METERS;
    localStorage.setItem(key, JSON.stringify(meters));
  },

  // Cached Residents
  getCachedResidents(): Resident[] {
    try {
      const data = localStorage.getItem(STORAGE_KEYS.CACHED_RESIDENTS);
      return data ? JSON.parse(data) : [];
    } catch {
      return [];
    }
  },

  setCachedResidents(residents: Resident[]): void {
    localStorage.setItem(STORAGE_KEYS.CACHED_RESIDENTS, JSON.stringify(residents));
  },

  // Customer Profile
  getCustomerProfile(): CustomerProfile | null {
    try {
      const data = localStorage.getItem(STORAGE_KEYS.CUSTOMER_PROFILE);
      return data ? JSON.parse(data) : null;
    } catch {
      return null;
    }
  },

  setCustomerProfile(profile: CustomerProfile | null): void {
    if (profile) {
      localStorage.setItem(STORAGE_KEYS.CUSTOMER_PROFILE, JSON.stringify(profile));
    } else {
      localStorage.removeItem(STORAGE_KEYS.CUSTOMER_PROFILE);
    }
  },

  // Sync Logs
  getSyncLogs(): SyncLog[] {
    try {
      const data = localStorage.getItem(STORAGE_KEYS.SYNC_LOGS);
      return data ? JSON.parse(data) : [];
    } catch {
      return [];
    }
  },

  addSyncLog(log: SyncLog): void {
    const logs = this.getSyncLogs();
    logs.unshift(log);
    localStorage.setItem(STORAGE_KEYS.SYNC_LOGS, JSON.stringify(logs.slice(0, 30)));
  },

  // Server URL
  getServerUrl(): string {
    const configuredUrl = import.meta.env.VITE_API_BASE_URL;
    const defaultUrl = configuredUrl || (import.meta.env.DEV ? '' : 'https://sycharsuppliers.com');
    return localStorage.getItem(STORAGE_KEYS.SERVER_URL) || defaultUrl;
  },

  setServerUrl(url: string): void {
    const normalized = url.trim().replace(/\/+$/, '');
    if (normalized) {
      localStorage.setItem(STORAGE_KEYS.SERVER_URL, normalized);
    } else {
      localStorage.removeItem(STORAGE_KEYS.SERVER_URL);
    }
  },

  // Active Role
  getActiveRole(): string | null {
    return localStorage.getItem(STORAGE_KEYS.ACTIVE_ROLE);
  },

  setActiveRole(role: string): void {
    localStorage.setItem(STORAGE_KEYS.ACTIVE_ROLE, role);
  },

  // Auth Token
  getToken(): string | null {
    return localStorage.getItem(STORAGE_KEYS.AUTH_TOKEN);
  },

  setToken(token: string | null): void {
    if (token) {
      localStorage.setItem(STORAGE_KEYS.AUTH_TOKEN, token);
    } else {
      localStorage.removeItem(STORAGE_KEYS.AUTH_TOKEN);
    }
  },

  // Auth User
  getUser(): any {
    try {
      const data = localStorage.getItem(STORAGE_KEYS.AUTH_USER);
      return data ? JSON.parse(data) : null;
    } catch {
      return null;
    }
  },

  setUser(user: any): void {
    if (user) {
      localStorage.setItem(STORAGE_KEYS.AUTH_USER, JSON.stringify(user));
    } else {
      localStorage.removeItem(STORAGE_KEYS.AUTH_USER);
    }
  },

  clearOfflineData(): void {
    localStorage.removeItem(STORAGE_KEYS.OFFLINE_READINGS);
    localStorage.removeItem(STORAGE_KEYS.CACHED_METERS);
    const customerId = this.getCustomerProfile()?.id;
    if (customerId) {
      localStorage.removeItem(`${STORAGE_KEYS.CACHED_CUSTOMER_METERS_PREFIX}${customerId}`);
    }
    localStorage.removeItem(STORAGE_KEYS.CACHED_RESIDENTS);
    localStorage.removeItem(STORAGE_KEYS.SYNC_LOGS);
  },

  clearAll(): void {
    localStorage.clear();
  },
};
