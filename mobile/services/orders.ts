import type { CheckoutResult, Order, Quote } from '@/lib/types';
import { api } from './api';

export const ordersService = {
  quote: (itemId: string) => api<{ data: Quote }>('/orders/quote', { query: { item_id: itemId } }).then((r) => r.data),

  /** Crée la commande et lance le paiement : page Paystack, ou demande Mobile Money (FeexPay) sur le téléphone. */
  checkout: (itemId: string, payment?: { provider: 'paystack' | 'feexpay'; network?: string; phone?: string }) =>
    api<CheckoutResult>('/orders/checkout', {
      method: 'POST',
      body: { item_id: itemId, ...(payment ?? {}) },
    }),

  list: (role?: 'buyer' | 'seller') => api<{ data: Order[] }>('/orders', { query: { role } }).then((r) => r.data),

  get: (id: string, signal?: AbortSignal) => api<{ data: Order }>(`/orders/${id}`, { signal }).then((r) => r.data),

  /** Le vendeur demande l'annulation : la commande est gelée, seule l'équipe rembourse ou refuse. */
  cancel: (id: string, reason: string) =>
    api<{ data: Order }>(`/orders/${id}/cancel`, { method: 'POST', body: { reason } }).then((r) => r.data),

  /** Signale un problème : la remise est suspendue jusqu'à la décision de l'équipe. */
  dispute: (id: string, reason: string) =>
    api<{ data: Order }>(`/orders/${id}/dispute`, { method: 'POST', body: { reason } }).then((r) => r.data),

  /** Le vendeur saisit le code PIN que l'acheteur lui communique à la remise. */
  confirmDelivery: (id: string, pin: string) =>
    api<{ data: Order }>(`/orders/${id}/confirm-delivery`, { method: 'POST', body: { pin } }).then((r) => r.data),
};
