import { useQueryClient } from '@tanstack/react-query';
import { Stack } from 'expo-router';
import { useState } from 'react';
import { FlatList, RefreshControl, Text, View } from 'react-native';

import { FilterBar, LoadMore } from '@/components/admin/AdminBits';
import { Badge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { EmptyState } from '@/components/ui/EmptyState';
import { ErrorState } from '@/components/ui/ErrorState';
import { LoadingView } from '@/components/ui/LoadingView';
import { ReasonSheet } from '@/components/ui/ReasonSheet';
import { ADMIN_KEY, usePagedList } from '@/hooks/useAdmin';
import { useToast } from '@/hooks/useToast';
import { WITHDRAWAL_STATUS, formatDateTime, formatPrice } from '@/lib/format';
import { colors } from '@/lib/theme';
import type { AdminWithdrawal } from '@/lib/types';
import { adminService } from '@/services/admin';

const FILTERS = [
  { value: 'requested', label: 'À payer' },
  { value: 'paid', label: 'Payés' },
  { value: 'rejected', label: 'Refusés' },
  { value: 'all', label: 'Tous' },
] as const;
type Filter = (typeof FILTERS)[number]['value'];

export default function AdminWithdrawalsScreen() {
  const queryClient = useQueryClient();
  const toast = useToast();
  const [filter, setFilter] = useState<Filter>('requested');
  const [payTarget, setPayTarget] = useState<AdminWithdrawal | null>(null);
  const [rejectTarget, setRejectTarget] = useState<AdminWithdrawal | null>(null);

  const list = usePagedList<AdminWithdrawal>('withdrawals', (page) => adminService.withdrawals({ page, ...(filter === 'all' ? {} : { status: filter }) }), { filter });

  const done = (message: string) => {
    void queryClient.invalidateQueries({ queryKey: ADMIN_KEY });
    toast.show({ message, icon: 'checkmark-circle', iconColor: '#22c55e' });
  };

  return (
    <View className="flex-1 bg-white">
      <Stack.Screen options={{ title: 'Retraits vendeurs' }} />
      <FilterBar options={[...FILTERS]} value={filter} onChange={setFilter} />

      {list.isLoading ? (
        <LoadingView />
      ) : list.isError ? (
        <ErrorState message={list.error?.message ?? 'Impossible de charger les retraits.'} onRetry={() => void list.refetch()} />
      ) : list.items.length === 0 ? (
        <EmptyState icon="cash-outline" title="Aucun retrait" message="Aucune demande dans cette catégorie." />
      ) : (
        <FlatList
          data={list.items}
          keyExtractor={(w) => w.id}
          contentContainerClassName="gap-3 px-4 pb-6"
          refreshControl={<RefreshControl refreshing={list.isRefetching} onRefresh={() => void list.refetch()} tintColor={colors.brand} />}
          renderItem={({ item: w }) => {
            const status = WITHDRAWAL_STATUS[w.status];
            return (
              <View className="gap-3 rounded-2xl border border-line p-3">
                <View className="flex-row items-center justify-between gap-2">
                  <Text className="text-lg font-extrabold text-navy">{formatPrice(w.amount, w.currency)}</Text>
                  <Badge text={status.label} tone={status.tone} />
                </View>
                <View className="gap-0.5">
                  <Text className="text-base font-semibold text-ink" numberOfLines={1}>
                    {w.user?.full_name ?? 'Utilisateur supprimé'}
                  </Text>
                  <Text className="text-sm text-ink" selectable>
                    {w.method_label} · {w.phone}
                  </Text>
                  <Text className="text-xs text-muted">Demandé le {formatDateTime(w.created_at)}</Text>
                  {w.reference ? <Text className="text-xs text-muted">Référence : {w.reference}</Text> : null}
                  {w.status === 'rejected' && w.note ? <Text className="text-xs text-muted">Motif : {w.note}</Text> : null}
                </View>
                {w.status === 'requested' ? (
                  <View className="flex-row gap-2">
                    <View className="flex-1">
                      <Button title="Marquer payé" size="sm" accessibilityLabelOverride={`Marquer payé le retrait de ${w.user?.full_name ?? ''}`} onPress={() => setPayTarget(w)} />
                    </View>
                    <View className="flex-1">
                      <Button title="Refuser" size="sm" variant="danger" accessibilityLabelOverride={`Refuser le retrait de ${w.user?.full_name ?? ''}`} onPress={() => setRejectTarget(w)} />
                    </View>
                  </View>
                ) : null}
              </View>
            );
          }}
          ListFooterComponent={<LoadMore visible={!!list.hasNextPage} loading={list.isFetchingNextPage} onPress={() => void list.fetchNextPage()} />}
        />
      )}

      <ReasonSheet
        visible={!!payTarget}
        title={`Payer ${payTarget ? formatPrice(payTarget.amount, payTarget.currency) : ''} ?`}
        message={payTarget ? `Envoyez d’abord l’argent par ${payTarget.method_label} au ${payTarget.phone}, puis confirmez ici. Le vendeur sera notifié.` : ''}
        confirmLabel="Confirmer l’envoi"
        minLength={0}
        reasonLabel="Référence de la transaction (facultatif)"
        onClose={() => setPayTarget(null)}
        onSubmit={async (reference) => {
          if (!payTarget) return;
          await adminService.payWithdrawal(payTarget.id, reference.trim());
          done('Retrait marqué comme payé');
        }}
      />
      <ReasonSheet
        visible={!!rejectTarget}
        title="Refuser ce retrait ?"
        message="Le montant est rendu au solde du vendeur, qui est notifié avec votre motif."
        confirmLabel="Refuser le retrait"
        destructive
        reasonLabel="Motif du refus"
        onClose={() => setRejectTarget(null)}
        onSubmit={async (reason) => {
          if (!rejectTarget) return;
          await adminService.rejectWithdrawal(rejectTarget.id, reason);
          done('Retrait refusé et remboursé');
        }}
      />
    </View>
  );
}
