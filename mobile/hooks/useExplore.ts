import { useQuery } from '@tanstack/react-query';

import type { ExploreResponse } from '@/lib/types';
import { api } from '@/services/api';

export function useExplore() {
  return useQuery({
    queryKey: ['explore'],
    queryFn: ({ signal }) => api<ExploreResponse>('/explore', { signal }),
    staleTime: 60_000,
  });
}
