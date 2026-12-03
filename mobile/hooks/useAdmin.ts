import { useInfiniteQuery, useQuery } from '@tanstack/react-query';

import type { Page } from '@/lib/types';
import { adminService } from '@/services/admin';

export const ADMIN_KEY = ['admin'] as const;

export const useAdminStats = (options: { enabled?: boolean } = {}) =>
  useQuery({ queryKey: [...ADMIN_KEY, 'stats'], queryFn: () => adminService.stats(), refetchOnMount: 'always', enabled: options.enabled ?? true, refetchInterval: 60_000 });

export const useAdminOrder = (id: string | undefined) =>
  useQuery({ queryKey: [...ADMIN_KEY, 'order', id], queryFn: () => adminService.order(id as string), enabled: !!id, refetchOnMount: 'always' });

export const useAdminCollections = () => useQuery({ queryKey: [...ADMIN_KEY, 'collections'], queryFn: () => adminService.collections(), refetchOnMount: 'always' });
export const useAdminCategories = () => useQuery({ queryKey: [...ADMIN_KEY, 'categories'], queryFn: () => adminService.categories(), refetchOnMount: 'always' });
export const useAdminAudit = () => useQuery({ queryKey: [...ADMIN_KEY, 'audit'], queryFn: () => adminService.audit(), refetchOnMount: 'always' });

/** Liste paginée (20 par page) avec « Charger plus » : commandes, utilisateurs, articles. */
export function usePagedList<T>(name: string, fetchPage: (page: number) => Promise<Page<T>>, filters: object) {
  const query = useInfiniteQuery({
    queryKey: [...ADMIN_KEY, name, filters],
    queryFn: ({ pageParam }) => fetchPage(pageParam),
    initialPageParam: 1,
    getNextPageParam: (last) => (last.meta.current_page < last.meta.last_page ? last.meta.current_page + 1 : undefined),
    refetchOnMount: 'always',
  });

  return {
    ...query,
    items: query.data?.pages.flatMap((page) => page.data) ?? [],
    total: query.data?.pages[0]?.meta.total ?? 0,
  };
}
