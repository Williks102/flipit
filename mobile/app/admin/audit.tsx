import { Stack } from 'expo-router';
import { FlatList, RefreshControl, Text, View } from 'react-native';

import { EmptyState } from '@/components/ui/EmptyState';
import { ErrorState } from '@/components/ui/ErrorState';
import { LoadingView } from '@/components/ui/LoadingView';
import { useAdminAudit } from '@/hooks/useAdmin';
import { AUDIT_LABELS, formatDateTime } from '@/lib/format';
import { colors } from '@/lib/theme';

/** Détail lisible d'une décision (raison, titre…), sans afficher d'identifiants techniques. */
const summarize = (details: Record<string, unknown> | null) =>
  details ? Object.entries(details).filter(([key]) => !key.endsWith('_id') && key !== 'fields').map(([, value]) => String(value)).join(' · ') : '';

export default function AdminAuditScreen() {
  const { data, isLoading, isError, error, refetch, isRefetching } = useAdminAudit();

  return (
    <View className="flex-1 bg-white">
      <Stack.Screen options={{ title: 'Journal des décisions' }} />

      {isLoading ? (
        <LoadingView />
      ) : isError || !data ? (
        <ErrorState message={error?.message ?? 'Impossible de charger le journal.'} onRetry={() => void refetch()} />
      ) : data.length === 0 ? (
        <EmptyState icon="list-outline" title="Journal vide" message="Les remboursements, suspensions et retraits décidés par l’équipe apparaîtront ici." />
      ) : (
        <FlatList
          data={data}
          keyExtractor={(entry) => entry.id}
          contentContainerClassName="gap-2 p-4"
          refreshControl={<RefreshControl refreshing={isRefetching} onRefresh={() => void refetch()} tintColor={colors.brand} />}
          renderItem={({ item }) => (
            <View className="gap-0.5 rounded-xl border border-line p-3">
              <View className="flex-row items-center justify-between gap-2">
                <Text className="text-base font-semibold text-ink">{AUDIT_LABELS[item.action] ?? item.action}</Text>
                <Text className="text-xs text-muted">{formatDateTime(item.created_at)}</Text>
              </View>
              <Text className="text-xs text-muted">par {item.admin ?? '—'}</Text>
              {summarize(item.details) ? <Text className="text-sm text-ink">{summarize(item.details)}</Text> : null}
            </View>
          )}
        />
      )}
    </View>
  );
}
