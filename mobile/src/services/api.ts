import axios, { AxiosInstance } from 'axios';
import { storage } from './storage';
import { Meter, Bill, Payment, Resident, OfflineReading } from '../types';

type ApiUser = {
  id: number;
  name: string;
  email: string;
  roles: string[];
  permissions?: string[];
};

class ApiService {
  private client: AxiosInstance;

  constructor() {
    this.client = axios.create({
      baseURL: storage.getServerUrl(),
      timeout: 20000,
      headers: {
        'Content-Type': 'application/json',
        Accept: 'application/json',
      },
    });

    this.client.interceptors.request.use((config) => {
      const token = storage.getToken();
      if (token) config.headers.Authorization = `Bearer ${token}`;
      config.baseURL = storage.getServerUrl();
      return config;
    });
  }

  private isNetworkError(error: unknown): boolean {
    return axios.isAxiosError(error) && !error.response;
  }

  private list(payload: any): any[] {
    const data = payload?.data ?? payload;
    if (Array.isArray(data)) return data;
    if (Array.isArray(data?.data)) return data.data;
    return [];
  }

  private meterFromApi(meter: any): Meter {
    const latest = meter.readings?.[0] ?? meter.latest_reading;
    return {
      ...meter,
      latest_reading:
        typeof latest === 'object'
          ? Number(latest.reading_value ?? latest.reading ?? 0)
          : latest == null
            ? undefined
            : Number(latest),
      latest_reading_date:
        typeof latest === 'object' ? latest.reading_date : meter.latest_reading_date,
      average_consumption: Number(meter.average_consumption ?? 0),
      meter_name: meter.meter_name || meter.meter_number,
    };
  }

  private billFromApi(bill: any): Bill {
    const total = Number(bill.total_amount ?? 0);
    const paid = Number(bill.paid_amount ?? bill.amount_paid ?? 0);
    const status = bill.is_paid
      ? 'paid'
      : bill.is_overdue
        ? 'overdue'
        : bill.is_partially_paid
          ? 'partially_paid'
          : bill.status;
    return {
      ...bill,
      account_id: Number(bill.account_id ?? bill.account?.id),
      billing_period: bill.billing_period,
      total_amount: total,
      amount_paid: paid,
      amount_due: Number(bill.balance ?? bill.amount_due ?? Math.max(0, total - paid)),
      status,
      due_date: bill.due_date,
      account: bill.account,
      meter: bill.meter ?? bill.details?.[0]?.meter,
      details: bill.details?.map((detail: any) => ({
        ...detail,
        meter_name: detail.meter?.name ?? detail.meter?.number ?? detail.meter_name,
        previous_reading: Number(detail.previous_reading ?? 0),
        current_reading: Number(detail.current_reading ?? 0),
        units_used: Number(detail.consumption ?? detail.units_used ?? 0),
        rate: Number(detail.rate ?? 0),
        amount: Number(detail.amount ?? 0),
      })),
      created_at: bill.created_at ?? bill.issued_at,
    };
  }

  private paymentFromApi(payment: any): Payment {
    return {
      ...payment,
      account_id: Number(payment.account_id ?? payment.account?.id),
      amount: Number(payment.amount ?? 0),
      payment_date: payment.payment_date,
      status: payment.status ?? 'pending',
      reconciliation_status: payment.reconciliation_status ?? 'pending',
    };
  }

  // --- Authentication ---
  async login(email: string, password: string): Promise<{ token: string; user: ApiUser }> {
    const { data } = await this.client.post('/api/v1/auth/login', {
      email,
      password,
      device_name: 'sychar-mobile-app',
    });
    storage.setToken(data.token);
    storage.setUser(data.user);
    return data;
  }

  async requestCustomerOtp(phone: string): Promise<void> {
    await this.client.post('/api/v1/auth/customer-login', { phone });
  }

  async customerLogin(phone: string, otp: string) {
    const { data } = await this.client.post('/api/v1/auth/customer-login', { phone, otp });
    storage.setToken(data.token);
    storage.setCustomerProfile(data.customer);
    return data;
  }

  async updateCustomerProfile(profileData: { name?: string; address?: string }) {
    const { data } = await this.client.put('/api/v1/customer/profile', profileData);
    return data.customer;
  }

  async updateStaffProfile(profileData: { name: string; email: string }) {
    const { data } = await this.client.put('/api/v1/auth/profile', profileData);
    storage.setUser(data.user);
    return data.user;
  }

  async logout(isCustomer: boolean): Promise<void> {
    try {
      await this.client.post(isCustomer ? '/api/v1/customer/logout' : '/api/v1/auth/logout');
    } finally {
      storage.setToken(null);
      storage.setUser(null);
      storage.setCustomerProfile(null);
    }
  }

  // --- Dashboard ---
  async getDashboardSummary() {
    const isCustomer = storage.getActiveRole() === 'customer';
    const { data } = await this.client.get(
      isCustomer ? '/api/v1/customer/dashboard' : '/api/v1/dashboard/summary'
    );
    return data;
  }

  // --- Meters ---
  async getMeters(search?: string, status?: string): Promise<Meter[]> {
    const isCustomer = storage.getActiveRole() === 'customer';
    const params: Record<string, string> = {};
    if (search) params.search = search;
    if (status && status !== 'all') params.status = status;
    params.per_page = '100';

    try {
      const { data } = await this.client.get(
        isCustomer ? '/api/v1/customer/meters' : '/api/v1/meters',
        { params }
      );
      const meters = this.list(data).map((meter) => this.meterFromApi(meter));
      if (!search && (!status || status === 'all')) {
        storage.setCachedMeters(meters, isCustomer, storage.getCustomerProfile()?.id);
      }
      return meters;
    } catch (error) {
      if (!this.isNetworkError(error)) throw error;
      const cached = storage
        .getCachedMeters(isCustomer, storage.getCustomerProfile()?.id)
        .map((meter) => this.meterFromApi(meter));
      if (!search && (!status || status === 'all')) return cached;
      return cached.filter((meter) => {
        const query = search?.toLowerCase();
        const matchesSearch =
          !query ||
          meter.meter_number.toLowerCase().includes(query) ||
          meter.meter_name.toLowerCase().includes(query) ||
          meter.resident?.name?.toLowerCase().includes(query) ||
          meter.location?.toLowerCase().includes(query);
        return matchesSearch && (!status || status === 'all' || meter.status === status);
      });
    }
  }

  async getMeter(id: number): Promise<Meter | null> {
    const { data } = await this.client.get(`/api/v1/meters/${id}`);
    return this.meterFromApi(data.data ?? data);
  }

  async getMeterReadings(meterId: number) {
    const { data } = await this.client.get('/api/v1/meter-readings', {
      params: { meter_id: meterId, per_page: 10 },
    });
    return this.list(data).map((reading) => ({
      ...reading,
      reading_value: Number(reading.reading_value ?? reading.reading ?? 0),
      consumption: Number(reading.consumption ?? 0),
    }));
  }

  // --- Readings and offline synchronization ---
  async submitSingleReading(readingData: {
    meter_id: number;
    reading_value: number;
    reading_date: string;
    reading_type?: string;
    notes?: string;
  }) {
    const { data } = await this.client.post('/api/v1/meter-readings', readingData);
    return data;
  }

  async syncBulkReadings(readings: OfflineReading[]) {
    const payload = {
      readings: readings.map((reading) => ({
        meter_id: reading.meter_id,
        reading_value: reading.reading_value,
        reading_date: reading.reading_date,
        reading_type: reading.reading_type,
        notes: reading.notes || '',
      })),
    };

    const { data } = await this.client.post('/api/v1/meter-readings/bulk', payload);
    return data;
  }

  // --- Bills ---
  async getBills(status?: string): Promise<Bill[]> {
    const isCustomer = storage.getActiveRole() === 'customer';
    const params = status && status !== 'all' ? { status } : {};
    const { data } = await this.client.get(
      isCustomer ? '/api/v1/customer/billings' : '/api/v1/billings',
      { params }
    );
    return this.list(data).map((bill) => this.billFromApi(bill));
  }

  // --- Payments ---
  async getPayments(): Promise<Payment[]> {
    const isCustomer = storage.getActiveRole() === 'customer';
    const { data } = await this.client.get(
      isCustomer ? '/api/v1/customer/payments' : '/api/v1/payments'
    );
    return this.list(data).map((payment) => this.paymentFromApi(payment));
  }

  async getPayment(id: number): Promise<Payment> {
    const isCustomer = storage.getActiveRole() === 'customer';
    const url = isCustomer
      ? `/api/v1/customer/payments/${id}`
      : `/api/v1/payments/${id}`;
    const { data } = await this.client.get(url);
    return this.paymentFromApi(data.data ?? data);
  }

  async initiateMpesaStkPush(phoneNumber: string, amount: number, accountId: number) {
    const isCustomer = storage.getActiveRole() === 'customer';
    const { data } = await this.client.post(
      isCustomer ? '/api/v1/customer/payments/stk-push' : '/api/v1/payments/stk-push',
      { account_id: accountId, amount, phone_number: phoneNumber }
    );
    return data;
  }

  // --- Residents ---
  async getResidents(): Promise<Resident[]> {
    try {
      const { data } = await this.client.get('/api/v1/residents', { params: { per_page: 100 } });
      const residents = this.list(data);
      storage.setCachedResidents(residents);
      return residents;
    } catch (error) {
      if (!this.isNetworkError(error)) throw error;
      return storage.getCachedResidents();
    }
  }
}

export const api = new ApiService();
