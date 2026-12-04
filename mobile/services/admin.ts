import type {
  AdminReport,
  AdminVerification,
  AdminWithdrawal,
  Item,
  AdminCategory,
  AdminCollection,
  AdminItem,
  AdminOrder,
  AdminStats,
  AdminUser,
  AuditEntry,
  Page,
} from '@/lib/types';
import { api } from './api';
import type { ItemPatch, NewItem } from './items';

type Query = Record<string, string | number | boolean | undefined>;

export const adminService = {
  stats: () => api<{ data: AdminStats }>('/admin/stats').then((r) => r.data),

  orders: (query: Query) => api<Page<AdminOrder>>('/admin/orders', { query }),
  order: (id: string) => api<{ data: AdminOrder }>(`/admin/orders/${id}`).then((r) => r.data),
  refundOrder: (id: string, note: string, amount?: number) =>
    api<{ data: AdminOrder }>(`/admin/orders/${id}/refund`, { method: 'POST', body: { note, ...(amount !== undefined ? { amount } : {}) } }).then((r) => r.data),
  releaseOrder: (id: string, note: string) =>
    api<{ data: AdminOrder }>(`/admin/orders/${id}/release`, { method: 'POST', body: { note } }).then((r) => r.data),
  declineCancellation: (id: string, note: string) =>
    api<{ data: AdminOrder }>(`/admin/orders/${id}/decline-cancellation`, { method: 'POST', body: { note } }).then((r) => r.data),
  unlockPin: (id: string) => api<{ data: AdminOrder }>(`/admin/orders/${id}/unlock-pin`, { method: 'POST' }).then((r) => r.data),

  users: (query: Query) => api<Page<AdminUser>>('/admin/users', { query }),
  blockUser: (id: string, reason: string) =>
    api<{ data: AdminUser }>(`/admin/users/${id}/block`, { method: 'POST', body: { reason } }).then((r) => r.data),
  unblockUser: (id: string) => api<{ data: AdminUser }>(`/admin/users/${id}/unblock`, { method: 'POST' }).then((r) => r.data),

  items: (query: Query) => api<Page<AdminItem>>('/admin/items', { query }),
  item: (id: string) => api<{ data: Item }>(`/admin/items/${id}`).then((r) => r.data),
  createItem: (body: NewItem) => api<{ data: Item }>('/admin/items', { method: 'POST', body }).then((r) => r.data),
  updateItem: (id: string, body: ItemPatch) => api<{ data: Item }>(`/admin/items/${id}`, { method: 'PATCH', body }).then((r) => r.data),
  removeItem: (id: string, reason: string) => api<{ message: string }>(`/admin/items/${id}`, { method: 'DELETE', body: { reason } }),

  collections: () => api<{ data: AdminCollection[] }>('/admin/collections').then((r) => r.data),
  createCollection: (body: Partial<AdminCollection>) => api<{ data: AdminCollection }>('/admin/collections', { method: 'POST', body }).then((r) => r.data),
  updateCollection: (id: number, body: Partial<AdminCollection>) =>
    api<{ data: AdminCollection }>(`/admin/collections/${id}`, { method: 'PATCH', body }).then((r) => r.data),
  deleteCollection: (id: number) => api<{ message: string }>(`/admin/collections/${id}`, { method: 'DELETE' }),

  categories: () => api<{ data: AdminCategory[] }>('/admin/categories').then((r) => r.data),
  createCategory: (name: string) => api<{ data: AdminCategory }>('/admin/categories', { method: 'POST', body: { name } }).then((r) => r.data),
  updateCategory: (id: number, body: Partial<Pick<AdminCategory, 'name' | 'is_active' | 'sort_order'>>) =>
    api<{ data: AdminCategory }>(`/admin/categories/${id}`, { method: 'PATCH', body }).then((r) => r.data),

  withdrawals: (query: Query) => api<Page<AdminWithdrawal>>('/admin/withdrawals', { query }),
  payWithdrawal: (id: string, reference: string) =>
    api<{ data: AdminWithdrawal }>(`/admin/withdrawals/${id}/pay`, { method: 'POST', body: reference ? { reference } : {} }).then((r) => r.data),
  rejectWithdrawal: (id: string, reason: string) =>
    api<{ data: AdminWithdrawal }>(`/admin/withdrawals/${id}/reject`, { method: 'POST', body: { reason } }).then((r) => r.data),

  audit: () => api<{ data: AuditEntry[] }>('/admin/audit').then((r) => r.data),

  reports: (query: Query) => api<Page<AdminReport>>('/admin/reports', { query }),
  handleReport: (id: string, status: 'resolved' | 'dismissed', note: string) =>
    api<{ data: AdminReport }>(`/admin/reports/${id}/handle`, { method: 'POST', body: { status, note } }).then((r) => r.data),

  verifications: (query: Query) => api<Page<AdminVerification>>('/admin/verifications', { query }),
  verificationDocument: (userId: string) => api<{ data: { url: string } }>(`/admin/verifications/${userId}/document`).then((r) => r.data.url),
  approveVerification: (userId: string) => api<{ data: AdminVerification }>(`/admin/verifications/${userId}/approve`, { method: 'POST' }).then((r) => r.data),
  rejectVerification: (userId: string, reason: string) =>
    api<{ data: AdminVerification }>(`/admin/verifications/${userId}/reject`, { method: 'POST', body: { reason } }).then((r) => r.data),
};
