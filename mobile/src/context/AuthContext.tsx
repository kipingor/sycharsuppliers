import React, { createContext, useContext, useState } from 'react';
import { User, RoleType, CustomerProfile } from '../types';
import { storage } from '../services/storage';
import { api } from '../services/api';

interface AuthContextType {
  user: User | null;
  customer: CustomerProfile | null;
  token: string | null;
  activeRole: RoleType;
  isCustomer: boolean;
  isAuthenticated: boolean;
  showOnboarding: boolean;
  setShowOnboarding: (show: boolean) => void;
  requestCustomerOtp: (phone: string) => Promise<void>;
  loginStaff: (email: string, password: string) => Promise<void>;
  loginCustomer: (phone: string, otp: string) => Promise<{ isFirstLogin: boolean }>;
  updateCustomerInfo: (data: Partial<CustomerProfile>) => Promise<void>;
  updateStaffInfo: (data: { name: string; email: string }) => Promise<void>;
  logout: () => Promise<void>;
}

const AuthContext = createContext<AuthContextType | undefined>(undefined);

export const AuthProvider: React.FC<{ children: React.ReactNode }> = ({ children }) => {
  const [token, setToken] = useState<string | null>(storage.getToken());
  const [activeRole, setActiveRole] = useState<RoleType>(
    storage.getActiveRole() === 'customer' ? 'customer' : 'field_officer'
  );
  const [user, setUser] = useState<User | null>(
    storage.getToken() && storage.getActiveRole() !== 'customer' ? storage.getUser() : null
  );
  const [customer, setCustomer] = useState<CustomerProfile | null>(
    storage.getToken() && storage.getActiveRole() === 'customer' ? storage.getCustomerProfile() : null
  );
  const [showOnboarding, setShowOnboarding] = useState<boolean>(false);

  const requestCustomerOtp = async (phone: string) => {
    await api.requestCustomerOtp(phone);
  };

  const loginStaff = async (email: string, password: string) => {
    const data = await api.login(email, password);
    const allowedRoles: RoleType[] = [
      'admin',
      'accountant',
      'field_agent',
      'field_officer',
      'manager',
      'sales',
    ];
    const roles = data.user.roles.filter(
      (role): role is RoleType => allowedRoles.includes(role as RoleType)
    );
    setToken(data.token);
    const staffUser = { ...data.user, roles };
    setUser(staffUser);
    storage.setUser(staffUser);
    setCustomer(null);

    const finalRole = roles[0] || 'field_officer';
    setActiveRole(finalRole);
    storage.setActiveRole(finalRole);
  };

  const loginCustomer = async (phone: string, otp: string) => {
    const data = await api.customerLogin(phone, otp);
    setToken(data.token);
    setCustomer(data.customer);
    setUser(null);
    setActiveRole('customer');
    storage.setActiveRole('customer');
    setShowOnboarding(!!data.is_first_login);

    return { isFirstLogin: !!data.is_first_login };
  };

  const updateCustomerInfo = async (data: Partial<CustomerProfile>) => {
    if (!customer) return;
    const updated = await api.updateCustomerProfile(data);
    setCustomer(updated);
    storage.setCustomerProfile(updated);
  };

  const updateStaffInfo = async (data: { name: string; email: string }) => {
    if (!user) return;
    const updated = await api.updateStaffProfile(data);
    setUser(updated);
    storage.setUser(updated);
  };

  const logout = async () => {
    try {
      await api.logout(activeRole === 'customer');
    } finally {
      setToken(null);
      setUser(null);
      setCustomer(null);
      setActiveRole('field_officer');
      storage.setActiveRole('');
    }
  };

  const isAuthenticated = !!token && (activeRole === 'customer' ? !!customer : !!user);

  return (
    <AuthContext.Provider
      value={{
        user,
        customer,
        token,
        activeRole,
        isCustomer: activeRole === 'customer',
        isAuthenticated,
        showOnboarding,
        setShowOnboarding,
        requestCustomerOtp,
        loginStaff,
        loginCustomer,
        updateCustomerInfo,
        updateStaffInfo,
        logout,
      }}
    >
      {children}
    </AuthContext.Provider>
  );
};

export const useAuth = () => {
  const context = useContext(AuthContext);
  if (!context) {
    throw new Error('useAuth must be used within an AuthProvider');
  }
  return context;
};
