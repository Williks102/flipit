import { router, Stack, useLocalSearchParams } from 'expo-router';
import { useState } from 'react';
import { FlatList, Pressable, RefreshControl, Text, View } from 'react-native';

import { FilterBar, LoadMore, SearchBox, useDebounced } from '@/components/admin/AdminBits';
import { Badge } from '@/components/ui/Badge';
import { EmptyState } from '@/components/ui/EmptyState';
import { ErrorState } from '@/components/ui/ErrorState';
import { LoadingView } from '@/components/ui/LoadingView';
import { usePagedList } from '@/hooks/useAdmin';
import { ORDER_STATUS, PAYMENT_ISSUE, formatDateTime, formatPrice } from '@/lib/format';
import { colors } from '@/lib/theme';
import type { AdminOrder } from '@/lib/types';
import { adminService } from '@/services/admin';

const ALL_FILTERS = [
  { value: 'attention', label: 'À traiter' },
  { value: 'disputed', label: 'Litiges' },
  { value: 'cancellation', label: 'Annulations' },
  { value: 'refund_failed', label: 'Remb. échoués' },
  { value: 'payment_issue', label: 'Paiements en échec' },
  { value: 'paid_in_escrow', label: 'Payées' },
  { value: 'completed', label: 'Terminées' },
  { value: 'refunded', label: 'Remboursées' },
  { value: 'all', label: 'Toutes' },
] as const;
export type OrderFilter = (typeof ALL_FILTERS)[number]['value'];

/** Liste des commandes de l'administration, restreinte à certains filtres selon l'écran (onglets Litiges, Remboursements…). */
export function AdminOrdersList({ filters = ALL_FILTERS.map((f) => f.value), initial, title = 'Commandes' }: { filters?: readonly OrderFilter[]; initial?: OrderFilter; title?: string }) {
  const options = ALL_FILTERS.filter((f) => filters.includes(f.value));
  const [filter, setFilter] = useState<OrderFilter>(initial && filters.includes(initial) ? initial : options[0].value);
  const [search, setSearch] = useState('');
  const q = useDebounced(search.trim());

  const filterParams = { filter, q };
  const list = usePagedList<AdminOrder>(
    'orders',
    (page) => adminService.orders({ page, q: q || undefined, ...(filter === 'attention' ? { attention: 1 } : filter === 'cancellation' ? { cancellation: 1 } : filter === 'refund_failed' ? { refund_failed: 1 } : filter === 'payment_issue' ? { payment_issue: 1 } : filter === 'all' ? {} : { status: filter }) }),
    filterParams,
  );

  return (
    <View className="flex-1 bg-white">
      <Stack.Screen options={{ title }} />
      <View className="pt-3">
        <SearchBox value={search} onChangeText={setSearch} placeholder="Article, nom, e-mail ou référence" />
      </View>
      {options.length > 1 ? <FilterBar options={[...options]} value={filter} onChange={setFilter} /> : null}

      {list.isLoading ? (
        <LoadingView />
      ) : list.isError ? (
        <ErrorState message={list.error?.message ?? 'Impossible de charger les commandes.'} onRetry={() => void list.refetch()} />
      ) : list.items.length === 0 ? (
        <EmptyState icon="receipt-outline" title="Aucune commande" message="Aucune commande ne correspond à ce filtre." />
      ) : (
        <FlatList
          data={list.items}
          keyExtractor={(order) => order.id}
          contentContainerClassName="gap-3 px-4 pb-6"
          refreshControl={<RefreshControl refreshing={list.isRefetching} onRefresh={() => void list.refetch()} tintColor={colors.brand} />}
          renderItem={({ item }) => <OrderRow order={item} />}
          ListFooterComponent={<LoadMore visible={!!list.hasNextPage} loading={list.isFetchingNextPage} onPress={() => void list.fetchNextPage()} />}
        />
      )}
    </View>
  );
}

export default function AdminOrdersScreen() {
  const params = useLocalSearchParams<{ filter?: OrderFilter }>();

  return <AdminOrdersList initial={params.filter ?? 'attention'} />;
}

function OrderRow({ order }: { order: AdminOrder }) {
  const status = ORDER_STATUS[order.status] ?? { label: order.status, tone: 'neutral' as const };

  return (
    <Pressable
      accessibilityRole="button"
      accessibilityLabel={`Commande ${order.item.title}, ${status.label}`}
      onPress={() => router.push({ pathname: '/admin/orders/[id]', params: { id: order.id } })}
      className={`gap-1.5 rounded-2xl border bg-white p-3 active:bg-surface ${order.status === 'disputed' || order.cancellation_requested_at || order.refund_status === 'failed' ? 'border-amber-400' : 'border-line'}`}>
      <View className="flex-row items-start justify-between gap-2">
        <Text className="flex-1 text-base font-semibold text-ink" numberOfLines={1}>
          {order.item.title}
        </Text>
        <Text className="text-base font-extrabold text-brand">{formatPrice(order.total_paid, order.currency)}</Text>
      </View>
      <Text className="text-sm text-muted" numberOfLines={1}>
        {order.buyer?.full_name ?? '—'} → {order.seller?.full_name ?? '—'} · {formatDateTime(order.created_at)}
      </Text>
      <View className="flex-row flex-wrap items-center gap-2">
        <Badge text={status.label} tone={status.tone} />
        {order.cancellation_requested_at && ['paid_in_escrow', 'shipped', 'delivered'].includes(order.status) ? <Badge text="Annulation demandée" tone="warning" /> : null}
        {order.resolution_note && PAYMENT_ISSUE[order.resolution_note] ? <Badge text="Incident de paiement" tone="warning" /> : null}
        {order.refund_status === 'failed' ? <Badge text="Remboursement échoué" tone="warning" /> : null}
        {order.is_stuck ? <Badge text="Bloquée" tone="warning" /> : null}
        {order.pin_locked ? <Badge text="PIN verrouillé" tone="warning" /> : null}
      </View>
    </Pressable>
  );
}
