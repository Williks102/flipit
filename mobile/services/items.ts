import type { Item, ItemCondition } from '@/lib/types';
import { api } from './api';

export interface NewItem {
  category_id: number;
  title: string;
  description?: string;
  price: number;
  condition: ItemCondition;
  size?: string;
  brand?: string;
  city: string;
  commune?: string;
  tags?: string[];
  images: { public_id: string }[];
}

export const itemsService = {
  create: (item: NewItem) => api<{ data: Item }>('/items', { method: 'POST', body: item }).then((r) => r.data),
};
