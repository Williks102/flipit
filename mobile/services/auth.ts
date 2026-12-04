import type { AuthResponse, User } from '@/lib/types';
import { api } from './api';

export interface RegisterPayload {
  full_name: string;
  email: string;
  phone: string;
  password: string;
  city?: string;
  commune?: string;
  accept_terms: boolean;
}

export const authService = {
  register: (payload: RegisterPayload) =>
    api<AuthResponse>('/auth/register', { method: 'POST', body: { ...payload, device_name: 'mobile' }, public: true }),

  login: (email: string, password: string) =>
    api<AuthResponse>('/auth/login', { method: 'POST', body: { email, password, device_name: 'mobile' }, public: true }),

  me: () => api<{ user: User }>('/auth/me'),

  /** Supprime (anonymise) le compte ; refusé tant qu'un solde, un retrait ou une vente est en cours. */
  deleteAccount: (password: string) => api<{ message: string }>('/auth/me', { method: 'DELETE', body: { password } }),

  /** Révoque le token côté serveur ; l'échec réseau ne doit pas empêcher la déconnexion locale. */
  logout: () => api<{ message: string }>('/auth/logout', { method: 'POST' }),
};
