import { Ionicons } from '@expo/vector-icons';
import { router, Stack } from 'expo-router';
import { Pressable, RefreshControl, ScrollView, Text, View } from 'react-native';

import { StatCard } from '@/components/admin/AdminBits';
import { ErrorState } from '@/components/ui/ErrorState';
import { LoadingView } from '@/components/ui/LoadingView';
import { useAdminStats } from '@/hooks/useAdmin';
import { formatPrice } from '@/lib/format';
import { colors } from '@/lib/theme';

const MENU = [
  { icon: 'receipt-outline', label: 'Commandes', path: '/admin/orders' },
  { icon: 'cash-outline', label: 'Retraits vendeurs', path: '/admin/withdrawals' },
  { icon: 'flag-outline', label: 'Signalements', path: '/admin/reports' },
  { icon: 'shield-checkmark-outline', label: 'Vérifications vendeurs', path: '/admin/verifications' },
  { icon: 'people-outline', label: 'Utilisateurs', path: '/admin/users' },
  { icon: 'pricetags-outline', label: 'Articles', path: '/admin/items' },
  { icon: 'images-outline', label: 'Collections Explore', path: '/admin/collections' },
  { icon: 'grid-outline', label: 'Catégories', path: '/admin/categories' },
  { icon: 'list-outline', label: 'Journal des décisions', path: '/admin/audit' },
] as const;

export default function AdminDashboard() {
  const { data, isLoading, isError, error, refetch, isRefetching } = useAdminStats();

  if (isLoading) return <LoadingView />;
  if (isError || !data) return <ErrorState message={error?.message ?? 'Impossible de charger les chiffres.'} onRetry={() => void refetch()} />;

  const cur = data.money.currency;
  const needsAttention = data.attention.disputed_orders + data.attention.stuck_orders + data.attention.cancellation_requests + data.attention.failed_refunds + data.attention.payment_issues + data.attention.pending_withdrawals + data.attention.open_reports + data.attention.pending_verifications > 0;

  return (
    <ScrollView
      className="flex-1 bg-white"
      contentContainerClassName="gap-5 p-4 pb-10"
      refreshControl={<RefreshControl refreshing={isRefetching} onRefresh={() => void refetch()} tintColor={colors.brand} />}>
      <Stack.Screen options={{ title: 'Administration' }} />

      <View className="gap-3">
        <Text className="text-lg font-bold text-navy">À traiter</Text>
        {needsAttention ? (
          <View className="flex-row flex-wrap gap-3">
            <StatCard label="Litiges ouverts" value={data.attention.disputed_orders} tone="alert" onPress={() => router.navigate('/disputes')} />
            <StatCard
              label={`Payées, non remises depuis ${data.attention.stuck_after_days} j`}
              value={data.attention.stuck_orders}
              tone="alert"
              onPress={() => router.push({ pathname: '/admin/orders', params: { filter: 'attention' } })}
            />
            {data.attention.cancellation_requests > 0 ? (
              <StatCard label="Demandes d’annulation" value={data.attention.cancellation_requests} tone="alert" onPress={() => router.navigate({ pathname: '/refunds', params: { filter: 'cancellation' } })} />
            ) : null}
            {data.attention.payment_issues > 0 ? (
              <StatCard label="Paiements en échec (7 j)" value={data.attention.payment_issues} tone="alert" onPress={() => router.navigate({ pathname: '/refunds', params: { filter: 'payment_issue' } })} />
            ) : null}
            {data.attention.failed_refunds > 0 ? (
              <StatCard label="Remboursements échoués" value={data.attention.failed_refunds} tone="alert" onPress={() => router.navigate({ pathname: '/refunds', params: { filter: 'refund_failed' } })} />
            ) : null}
            {data.attention.open_reports > 0 ? (
              <StatCard label="Signalements à traiter" value={data.attention.open_reports} tone="alert" onPress={() => router.push('/admin/reports')} />
            ) : null}
            {data.attention.pending_verifications > 0 ? (
              <StatCard label="Vérifications à examiner" value={data.attention.pending_verifications} tone="alert" onPress={() => router.push('/admin/verifications')} />
            ) : null}
            {data.attention.pending_withdrawals > 0 ? (
              <StatCard label="Retraits à payer" value={data.attention.pending_withdrawals} tone="alert" onPress={() => router.navigate('/payouts')} />
            ) : null}
          </View>
        ) : (
          <View className="flex-row items-center gap-3 rounded-2xl bg-green-50 p-4">
            <Ionicons name="checkmark-circle" size={22} color={colors.success} />
            <Text className="flex-1 text-sm text-green-800">Rien à traiter : aucun litige, annulation, remboursement échoué, commande bloquée ni retrait.</Text>
          </View>
        )}
      </View>

      <View className="gap-3">
        <Text className="text-lg font-bold text-navy">Argent</Text>
        <View className="flex-row flex-wrap gap-3">
          <StatCard label="En séquestre" value={formatPrice(data.money.in_escrow, cur)} tone="money" />
          <StatCard label="Dû aux vendeurs (portefeuilles)" value={formatPrice(data.money.sellers_wallets, cur)} />
          <StatCard label="Volume des ventes" value={formatPrice(data.money.sales_volume, cur)} />
          <StatCard label="Frais de protection encaissés" value={formatPrice(data.money.platform_fees, cur)} />
        </View>
      </View>

      <View className="gap-3">
        <Text className="text-lg font-bold text-navy">Activité</Text>
        <View className="flex-row flex-wrap gap-3">
          <StatCard label="Utilisateurs" value={data.users.total} />
          <StatCard label="Nouveaux (7 jours)" value={data.users.new_last_7_days} />
          <StatCard label="Articles en vente" value={data.items.available} />
          <StatCard label="Articles vendus" value={data.items.sold} />
          <StatCard label="Commandes payées" value={data.orders.paid_in_escrow} />
          <StatCard label="Commandes terminées" value={data.orders.completed} />
        </View>
      </View>

      <View className="overflow-hidden rounded-2xl border border-line">
        {MENU.map((row, index) => (
          <Pressable
            key={row.path}
            accessibilityRole="button"
            accessibilityLabel={row.label}
            onPress={() => router.push(row.path)}
            className={`flex-row items-center gap-3 bg-white px-4 py-4 active:bg-surface ${index < MENU.length - 1 ? 'border-b border-line' : ''}`}>
            <Ionicons name={row.icon} size={22} color={colors.navy} />
            <Text className="flex-1 text-base font-medium text-ink">{row.label}</Text>
            <Ionicons name="chevron-forward" size={18} color={colors.muted} />
          </Pressable>
        ))}
      </View>
    </ScrollView>
  );
}
