import type { Order, Quote } from '@/lib/types';
import { api } from './api';

export const ordersService = {
  quote: (itemId: string) => api<{ data: Quote }>('/orders/quote', { query: { item_id: itemId } }).then((r) => r.data),

  /** Crée la commande et renvoie l'adresse de paiement Paystack. */
  checkout: (itemId: string) =>
    api<{ data: Order; authorization_url: string; reference: string }>('/orders/checkout', {
      method: 'POST',
      body: { item_id: itemId },
    }),

  list: (role?: 'buyer' | 'seller') => api<{ data: Order[] }>('/orders', { query: { role } }).then((r) => r.data),

  get: (id: string, signal?: AbortSignal) => api<{ data: Order }>(`/orders/${id}`, { signal }).then((r) => r.data),

  /** Le vendeur saisit le code PIN que l'acheteur lui communique à la remise. */
  confirmDelivery: (id: string, pin: string) =>
    api<{ data: Order }>(`/orders/${id}/confirm-delivery`, { method: 'POST', body: { pin } }).then((r) => r.data),
};
