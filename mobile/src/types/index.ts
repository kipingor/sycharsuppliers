export type RoleType =
  | 'admin'
  | 'accountant'
  | 'field_agent'
  | 'field_officer'
  | 'manager'
  | 'sales'
  | 'customer';

export interface User {
  id: number;
  name: string;
  email: string;
  roles: RoleType[];
  permissions?: string[];
  avatar?: string;
  phone?: string;
  title?: string;
}

export interface CustomerProfile {
  id: number;
  name: string;
  email: string;
  phone: string;
  address: string;
  unit_number?: string;
  account_id?: number;
  account_number: string;
  national_id?: string;
  emergency_contact?: string;
  notify_sms?: boolean;
  notify_whatsapp?: boolean;
  notify_email?: boolean;
  is_first_login?: boolean;
  balance?: number;
  meters_count?: number;
}

export interface Resident {
  id: number;
  name: string;
  email?: string;
  phone: string;
  address?: string;
  account_number?: string;
  account_id?: number;
  unit_number?: string;
  balance?: number;
  meters_count?: number;
}

export interface Account {
  id: number;
  name: string;
  account_number: string;
  email?: string;
  phone?: string;
  address?: string;
  status: 'active' | 'inactive' | 'closed';
  current_balance: number;
  resident_id?: number;
}

export interface Meter {
  id: number;
  meter_number: string;
  meter_name: string;
  location?: string;
  status: 'active' | 'inactive' | 'replaced' | 'faulty';
  total_units?: number;
  total_billed?: number;
  total_paid?: number;
  balance_due?: number;
  installed_at?: string;
  meter_type?: string;
  latest_reading?: number;
  latest_reading_date?: string;
  average_consumption?: number;
  account_id?: number;
  account?: Account;
  resident_id?: number;
  resident?: Resident;
}

export interface MeterReading {
  id: number;
  meter_id: number;
  reading: number;
  reading_value: number;
  reading_date: string;
  reading_type: 'actual' | 'estimated' | 'calculated' | 'correction';
  notes?: string;
  consumption: number;
  photo_url?: string;
  gps_latitude?: number;
  gps_longitude?: number;
  synced?: boolean;
  meter?: {
    id: number;
    meter_number: string;
    meter_name: string;
    account?: {
      id: number;
      name: string;
      account_number: string;
    };
  };
  reader?: {
    id: number;
    name: string;
  };
}

export interface OfflineReading {
  id: string; // client uuid
  meter_id: number;
  meter_number: string;
  meter_name: string;
  resident_name: string;
  previous_reading: number;
  reading_value: number;
  consumption: number;
  reading_date: string;
  reading_type: 'actual' | 'estimated' | 'correction';
  notes?: string;
  photo_base64?: string;
  gps_latitude?: number;
  gps_longitude?: number;
  timestamp: number;
  status: 'pending' | 'syncing' | 'failed' | 'synced';
  error_message?: string;
}

export interface BillingDetail {
  id: number;
  billing_id: number;
  meter_id?: number;
  meter_name?: string;
  previous_reading: number;
  current_reading: number;
  units_used: number;
  rate: number;
  amount: number;
}

export interface Bill {
  id: number;
  account_id?: number;
  meter_id?: number;
  billing_period: string;
  total_amount: number;
  amount_paid: number;
  amount_due: number;
  carry_forward?: number;
  due_date: string;
  status: 'pending' | 'paid' | 'overdue' | 'partially_paid' | 'voided';
  account?: Account;
  meter?: Meter;
  details?: BillingDetail[];
  created_at: string;
}

export interface Payment {
  id: number;
  account_id: number;
  billing_id?: number;
  amount: number;
  payment_date: string;
  method: 'M-Pesa' | 'Cash' | 'Bank Transfer' | 'Cheque' | 'Card';
  reference?: string;
  transaction_id?: string;
  phone_number?: string;
  status: 'pending' | 'completed' | 'failed' | 'reversed';
  reconciliation_status: 'pending' | 'reconciled' | 'partially_reconciled';
  account?: Account;
  created_at?: string;
}

export interface SyncLog {
  id: string;
  timestamp: string;
  readings_synced: number;
  status: 'success' | 'partial' | 'failed';
  details: string;
}

export interface StaffAnnouncement {
  id: number;
  title: string;
  content: string;
  priority: 'low' | 'medium' | 'high' | 'urgent';
  author: string;
  date: string;
  read: boolean;
}
