import type { Item, ItemCondition } from '@/lib/types';
import { api } from './api';

export interface NewItem {
  category_id: number;
  title: string;
  description?: string | null;
  price: number;
  condition: ItemCondition;
  size?: string | null;
  brand?: string | null;
  city: string;
  commune?: string | null;
  tags?: string[];
  images: { public_id: string }[];
}

export type ItemPatch = Partial<NewItem>;

export const itemsService = {
  create: (item: NewItem) => api<{ data: Item }>('/items', { method: 'POST', body: item }).then((r) => r.data),
  update: (id: string, patch: ItemPatch) => api<{ data: Item }>(`/items/${id}`, { method: 'PATCH', body: patch }).then((r) => r.data),
  remove: (id: string) => api<{ message: string }>(`/items/${id}`, { method: 'DELETE' }),
};
