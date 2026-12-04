import type { PublicProfile, ReportReason, User } from '@/lib/types';
import { api } from './api';

export const REPORT_REASONS: { value: ReportReason; label: string }[] = [
  { value: 'scam', label: 'Arnaque ou fraude' },
  { value: 'fake', label: 'Contrefaçon / non conforme' },
  { value: 'prohibited', label: 'Article interdit' },
  { value: 'inappropriate', label: 'Contenu inapproprié' },
  { value: 'harassment', label: 'Harcèlement' },
  { value: 'other', label: 'Autre' },
];

export const trustService = {
  report: (body: { target_type: 'item' | 'user'; target_id: string; reason: ReportReason; details?: string }) =>
    api<{ message: string }>('/reports', { method: 'POST', body }),

  reviewOrder: (orderId: string, rating: number, comment?: string) =>
    api<{ data: { rating: number; comment: string | null } }>(`/orders/${orderId}/review`, { method: 'POST', body: { rating, ...(comment ? { comment } : {}) } }).then((r) => r.data),

  profile: (userId: string) => api<{ data: PublicProfile }>(`/users/${userId}/reviews`).then((r) => r.data),

  requestVerification: (documentId: string) => api<{ user: User }>('/me/verification', { method: 'POST', body: { document_id: documentId } }),
};
