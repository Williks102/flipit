import { useQuery } from '@tanstack/react-query';

import type { Item } from '@/lib/types';
import { api } from '@/services/api';

/** Articles mis en vente par l'utilisateur, tous statuts confondus. */
export function useMyItems() {
  return useQuery({
    queryKey: ['my-items'],
    queryFn: async ({ signal }) => (await api<{ data: Item[] }>('/me/items', { signal })).data,
  });
}
