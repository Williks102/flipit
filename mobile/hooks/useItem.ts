import { useQuery } from '@tanstack/react-query';

import type { Item } from '@/lib/types';
import { api } from '@/services/api';

export function useItem(id: string | undefined) {
  return useQuery({
    queryKey: ['item', id],
    queryFn: async ({ signal }) => (await api<{ data: Item }>(`/items/${id}`, { signal })).data,
    enabled: !!id,
  });
}
