import type { Withdrawal, WithdrawalsResponse } from '@/lib/types';
import { api } from './api';

export const walletService = {
  list: () => api<WithdrawalsResponse>('/withdrawals'),
  request: (body: { amount: number; method: string; phone: string }) => api<{ data: Withdrawal }>('/withdrawals', { method: 'POST', body }).then((r) => r.data),
  cancel: (id: string) => api<{ data: Withdrawal }>(`/withdrawals/${id}/cancel`, { method: 'POST' }).then((r) => r.data),
};
