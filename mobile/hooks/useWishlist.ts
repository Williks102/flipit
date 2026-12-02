import { useQuery } from '@tanstack/react-query';

import type { Item } from '@/lib/types';
import { api } from '@/services/api';

export const WISHLIST_KEY = ['wishlist'] as const;

/** Articles que l'utilisateur a likés (like ou super like) et qui sont toujours disponibles. */
export function useWishlist() {
  return useQuery({
    queryKey: WISHLIST_KEY,
    queryFn: async ({ signal }) => (await api<{ data: Item[] }>('/wishlist', { signal })).data,
  });
}
