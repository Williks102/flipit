import { useQueryClient } from '@tanstack/react-query';
import { router, Stack } from 'expo-router';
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
import { formatDateTime } from '@/lib/format';
import { colors } from '@/lib/theme';
import type { AdminReport } from '@/lib/types';
import { adminService } from '@/services/admin';

const FILTERS = [
  { value: 'open', label: 'À traiter' },
  { value: 'resolved', label: 'Traités' },
  { value: 'dismissed', label: 'Classés' },
] as const;
type Filter = (typeof FILTERS)[number]['value'];

/** File des signalements d'articles et d'utilisateurs : l'équipe les traite (action prise) ou les classe. */
export default function AdminReportsScreen() {
  const queryClient = useQueryClient();
  const toast = useToast();
  const [filter, setFilter] = useState<Filter>('open');
  const [target, setTarget] = useState<{ report: AdminReport; status: 'resolved' | 'dismissed' } | null>(null);

  const list = usePagedList<AdminReport>('reports', (page) => adminService.reports({ page, status: filter }), { filter });

  return (
    <View className="flex-1 bg-white">
      <Stack.Screen options={{ title: 'Signalements' }} />
      <FilterBar options={[...FILTERS]} value={filter} onChange={setFilter} />

      {list.isLoading ? (
        <LoadingView />
      ) : list.isError ? (
        <ErrorState message={list.error?.message ?? 'Impossible de charger les signalements.'} onRetry={() => void list.refetch()} />
      ) : list.items.length === 0 ? (
        <EmptyState icon="flag-outline" title="Aucun signalement" message="Rien dans cette catégorie." />
      ) : (
        <FlatList
          data={list.items}
          keyExtractor={(r) => r.id}
          contentContainerClassName="gap-3 px-4 pb-6"
          refreshControl={<RefreshControl refreshing={list.isRefetching} onRefresh={() => void list.refetch()} tintColor={colors.brand} />}
          renderItem={({ item: r }) => (
            <View className="gap-3 rounded-2xl border border-line p-3">
              <View className="flex-row items-center justify-between gap-2">
                <Badge text={r.target_type === 'item' ? 'Article' : 'Utilisateur'} tone="neutral" />
                <Text className="text-xs text-muted">{formatDateTime(r.created_at)}</Text>
              </View>
              <View className="gap-0.5">
                <Text className="text-base font-semibold text-ink">{r.target?.label ?? 'Élément supprimé'}</Text>
                {r.target_type === 'item' && r.target?.owner_name ? <Text className="text-sm text-muted">Vendeur : {r.target.owner_name}</Text> : null}
                <Text className="text-sm font-semibold text-danger">{r.reason_label}</Text>
                {r.details ? <Text className="text-sm text-ink">« {r.details} »</Text> : null}
                <Text className="text-xs text-muted">Signalé par {r.reporter?.full_name ?? 'un utilisateur supprimé'}</Text>
                {r.handled_note ? <Text className="text-xs text-muted">Note : {r.handled_note}</Text> : null}
              </View>
              {r.target ? (
                <Button
                  title={r.target_type === 'item' ? 'Voir l’article' : 'Voir le profil'}
                  size="sm"
                  variant="secondary"
                  onPress={() => (r.target_type === 'item' ? router.push({ pathname: '/item/[id]', params: { id: r.target!.id } }) : router.push({ pathname: '/users/[id]', params: { id: r.target!.id } }))}
                />
              ) : null}
              {r.status === 'open' ? (
                <View className="flex-row gap-2">
                  <View className="flex-1">
                    <Button title="Traité" size="sm" accessibilityLabelOverride={`Marquer traité : ${r.target?.label ?? ''}`} onPress={() => setTarget({ report: r, status: 'resolved' })} />
                  </View>
                  <View className="flex-1">
                    <Button title="Classer" size="sm" variant="ghost" accessibilityLabelOverride={`Classer sans suite : ${r.target?.label ?? ''}`} onPress={() => setTarget({ report: r, status: 'dismissed' })} />
                  </View>
                </View>
              ) : null}
            </View>
          )}
          ListFooterComponent={<LoadMore visible={!!list.hasNextPage} loading={list.isFetchingNextPage} onPress={() => void list.fetchNextPage()} />}
        />
      )}

      <ReasonSheet
        visible={!!target}
        title={target?.status === 'resolved' ? 'Signalement traité' : 'Classer sans suite'}
        message="Pensez à retirer l’article ou suspendre le compte avant de clore, si nécessaire. Votre note est conservée dans le journal."
        confirmLabel="Valider"
        reasonLabel="Note (action prise)"
        onClose={() => setTarget(null)}
        onSubmit={async (note) => {
          if (!target) return;
          await adminService.handleReport(target.report.id, target.status, note);
          setTarget(null);
          void queryClient.invalidateQueries({ queryKey: ADMIN_KEY });
          toast.show({ message: 'Signalement clos', icon: 'checkmark-circle', iconColor: '#22c55e' });
        }}
      />
    </View>
  );
}
