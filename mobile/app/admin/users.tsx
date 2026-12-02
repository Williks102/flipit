import { useQueryClient } from '@tanstack/react-query';
import { Stack } from 'expo-router';
import { useState } from 'react';
import { FlatList, RefreshControl, Text, View } from 'react-native';

import { FilterBar, LoadMore, SearchBox, useDebounced } from '@/components/admin/AdminBits';
import { Avatar } from '@/components/ui/Avatar';
import { Badge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { EmptyState } from '@/components/ui/EmptyState';
import { ErrorState } from '@/components/ui/ErrorState';
import { LoadingView } from '@/components/ui/LoadingView';
import { ReasonSheet } from '@/components/ui/ReasonSheet';
import { ADMIN_KEY, usePagedList } from '@/hooks/useAdmin';
import { useToast } from '@/hooks/useToast';
import { formatPrice } from '@/lib/format';
import { colors } from '@/lib/theme';
import type { AdminUser } from '@/lib/types';
import { ApiError } from '@/services/api';
import { adminService } from '@/services/admin';

const FILTERS = [
  { value: 'all', label: 'Tous' },
  { value: 'blocked', label: 'Suspendus' },
] as const;

export default function AdminUsersScreen() {
  const queryClient = useQueryClient();
  const toast = useToast();
  const [filter, setFilter] = useState<'all' | 'blocked'>('all');
  const [search, setSearch] = useState('');
  const q = useDebounced(search.trim());
  const [target, setTarget] = useState<AdminUser | null>(null);

  const list = usePagedList<AdminUser>(
    'users',
    (page) => adminService.users({ page, q: q || undefined, ...(filter === 'blocked' ? { blocked: 1 } : {}) }),
    { filter, q },
  );

  async function unblock(user: AdminUser) {
    try {
      await adminService.unblockUser(user.id);
      void queryClient.invalidateQueries({ queryKey: ADMIN_KEY });
      toast.show({ message: `${user.full_name} peut de nouveau se connecter`, icon: 'checkmark-circle', iconColor: '#22c55e' });
    } catch (e) {
      toast.show({ message: e instanceof ApiError ? e.message : 'Action impossible.', icon: 'alert-circle', iconColor: '#f87171' });
    }
  }

  return (
    <View className="flex-1 bg-white">
      <Stack.Screen options={{ title: 'Utilisateurs' }} />
      <View className="pt-3">
        <SearchBox value={search} onChangeText={setSearch} placeholder="Nom, e-mail ou téléphone" />
      </View>
      <FilterBar options={[...FILTERS]} value={filter} onChange={setFilter} />

      {list.isLoading ? (
        <LoadingView />
      ) : list.isError ? (
        <ErrorState message={list.error?.message ?? 'Impossible de charger les utilisateurs.'} onRetry={() => void list.refetch()} />
      ) : list.items.length === 0 ? (
        <EmptyState icon="people-outline" title="Aucun utilisateur" message="Aucun compte ne correspond à cette recherche." />
      ) : (
        <FlatList
          data={list.items}
          keyExtractor={(user) => user.id}
          contentContainerClassName="gap-3 px-4 pb-6"
          refreshControl={<RefreshControl refreshing={list.isRefetching} onRefresh={() => void list.refetch()} tintColor={colors.brand} />}
          renderItem={({ item: user }) => (
            <View className="gap-3 rounded-2xl border border-line p-3">
              <View className="flex-row items-center gap-3">
                <Avatar name={user.full_name} size={44} />
                <View className="flex-1 gap-0.5">
                  <Text className="text-base font-semibold text-ink" numberOfLines={1}>
                    {user.full_name}
                  </Text>
                  <Text className="text-xs text-muted" numberOfLines={1} selectable>
                    {user.email} · {user.phone}
                  </Text>
                  <Text className="text-xs text-muted">
                    {user.city} · {user.items_count ?? 0} article(s) · solde {formatPrice(user.wallet_balance)}
                  </Text>
                </View>
              </View>
              <View className="flex-row items-center justify-between gap-2">
                <View className="flex-row gap-2">
                  {user.is_admin ? <Badge text="Administrateur" tone="brand" /> : null}
                  {user.blocked_at ? <Badge text="Suspendu" tone="warning" /> : null}
                </View>
                {user.is_admin ? null : user.blocked_at ? (
                  <View className="w-36">
                    <Button title="Réactiver" size="sm" variant="secondary" accessibilityLabelOverride={`Réactiver ${user.full_name}`} onPress={() => void unblock(user)} />
                  </View>
                ) : (
                  <View className="w-36">
                    <Button title="Suspendre" size="sm" variant="danger" accessibilityLabelOverride={`Suspendre ${user.full_name}`} onPress={() => setTarget(user)} />
                  </View>
                )}
              </View>
            </View>
          )}
          ListFooterComponent={<LoadMore visible={!!list.hasNextPage} loading={list.isFetchingNextPage} onPress={() => void list.fetchNextPage()} />}
        />
      )}

      <ReasonSheet
        visible={!!target}
        title={`Suspendre ${target?.full_name ?? ''} ?`}
        message="Le compte ne pourra plus se connecter et sera déconnecté immédiatement. Les commandes en cours ne sont pas modifiées."
        confirmLabel="Suspendre le compte"
        destructive
        reasonLabel="Raison de la suspension"
        onClose={() => setTarget(null)}
        onSubmit={async (reason) => {
          if (!target) return;
          await adminService.blockUser(target.id, reason);
          void queryClient.invalidateQueries({ queryKey: ADMIN_KEY });
          toast.show({ message: `${target.full_name} est suspendu`, icon: 'checkmark-circle', iconColor: '#22c55e' });
          setTarget(null);
        }}
      />
    </View>
  );
}
