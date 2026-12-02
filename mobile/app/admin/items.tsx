import { useQueryClient } from '@tanstack/react-query';
import { Image } from 'expo-image';
import { Ionicons } from '@expo/vector-icons';
import { router, Stack } from 'expo-router';
import { useState } from 'react';
import { FlatList, Pressable, RefreshControl, Text, View } from 'react-native';

import { FilterBar, LoadMore, SearchBox, useDebounced } from '@/components/admin/AdminBits';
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
import type { AdminItem } from '@/lib/types';
import { adminService } from '@/services/admin';

const FILTERS = [
  { value: 'all', label: 'Tous' },
  { value: 'available', label: 'En vente' },
  { value: 'reserved', label: 'Réservés' },
  { value: 'sold', label: 'Vendus' },
] as const;
const STATUS = { available: { label: 'En vente', tone: 'success' }, reserved: { label: 'Réservé', tone: 'warning' }, sold: { label: 'Vendu', tone: 'neutral' } } as const;

export default function AdminItemsScreen() {
  const queryClient = useQueryClient();
  const toast = useToast();
  const [filter, setFilter] = useState<(typeof FILTERS)[number]['value']>('all');
  const [search, setSearch] = useState('');
  const q = useDebounced(search.trim());
  const [target, setTarget] = useState<AdminItem | null>(null);

  const list = usePagedList<AdminItem>('items', (page) => adminService.items({ page, q: q || undefined, status: filter === 'all' ? undefined : filter }), { filter, q });

  return (
    <View className="flex-1 bg-white">
      <Stack.Screen
        options={{
          title: 'Articles',
          headerRight: () => (
            <Pressable accessibilityRole="button" accessibilityLabel="Nouvel article" hitSlop={8} onPress={() => router.push('/admin/item-form')}>
              <Ionicons name="add-circle" size={28} color={colors.brand} />
            </Pressable>
          ),
        }}
      />
      <View className="pt-3">
        <SearchBox value={search} onChangeText={setSearch} placeholder="Titre ou marque" />
      </View>
      <FilterBar options={[...FILTERS]} value={filter} onChange={setFilter} />

      {list.isLoading ? (
        <LoadingView />
      ) : list.isError ? (
        <ErrorState message={list.error?.message ?? 'Impossible de charger les articles.'} onRetry={() => void list.refetch()} />
      ) : list.items.length === 0 ? (
        <EmptyState icon="pricetags-outline" title="Aucun article" message="Aucun article ne correspond à cette recherche." />
      ) : (
        <FlatList
          data={list.items}
          keyExtractor={(item) => item.id}
          contentContainerClassName="gap-3 px-4 pb-6"
          refreshControl={<RefreshControl refreshing={list.isRefetching} onRefresh={() => void list.refetch()} tintColor={colors.brand} />}
          renderItem={({ item }) => (
            <View className="gap-3 rounded-2xl border border-line p-3">
             <Pressable
              accessibilityRole="button"
              accessibilityLabel={`Ouvrir ${item.title}`}
              onPress={() => router.push({ pathname: '/admin/item-form', params: { id: item.id } })}
              className="flex-row items-center gap-3 active:opacity-80">
              {item.thumb_url ? <Image source={{ uri: item.thumb_url }} contentFit="cover" style={{ width: 56, height: 70, borderRadius: 10 }} /> : null}
              <View className="flex-1 gap-1">
                <Text className="text-base font-semibold text-ink" numberOfLines={1}>
                  {item.title}
                </Text>
                <Text className="text-xs text-muted" numberOfLines={1}>
                  {item.seller?.full_name ?? '—'} · {item.city}
                </Text>
                <View className="flex-row items-center gap-2">
                  <Text className="text-base font-extrabold text-brand">{formatPrice(item.price, item.currency)}</Text>
                  <Badge text={STATUS[item.status].label} tone={STATUS[item.status].tone} />
                </View>
              </View>
              <Ionicons name="chevron-forward" size={18} color={colors.muted} />
             </Pressable>
             <View className="flex-row gap-2">
              <View className="flex-1">
                <Button title="Modifier" size="sm" variant="secondary" icon="create-outline" accessibilityLabelOverride={`Modifier ${item.title}`} onPress={() => router.push({ pathname: '/admin/item-form', params: { id: item.id } })} />
              </View>
              <View className="flex-1">
                <Button title="Retirer" size="sm" variant="danger" icon="trash-outline" accessibilityLabelOverride={`Retirer ${item.title}`} onPress={() => setTarget(item)} />
              </View>
             </View>
            </View>
          )}
          ListFooterComponent={<LoadMore visible={!!list.hasNextPage} loading={list.isFetchingNextPage} onPress={() => void list.fetchNextPage()} />}
        />
      )}

      <ReasonSheet
        visible={!!target}
        title="Retirer cet article ?"
        message={`« ${target?.title ?? ''} » sera supprimé définitivement. Impossible s’il a une commande payée.`}
        confirmLabel="Retirer l’article"
        destructive
        reasonLabel="Raison du retrait"
        onClose={() => setTarget(null)}
        onSubmit={async (reason) => {
          if (!target) return;
          await adminService.removeItem(target.id, reason);
          void queryClient.invalidateQueries({ queryKey: ADMIN_KEY });
          toast.show({ message: 'Article retiré', icon: 'checkmark-circle', iconColor: '#22c55e' });
          setTarget(null);
        }}
      />
    </View>
  );
}
