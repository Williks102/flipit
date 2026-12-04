import { useQueryClient } from '@tanstack/react-query';
import { Stack } from 'expo-router';
import { useState } from 'react';
import { FlatList, Linking, RefreshControl, Text, View } from 'react-native';

import { LoadMore } from '@/components/admin/AdminBits';
import { Button } from '@/components/ui/Button';
import { EmptyState } from '@/components/ui/EmptyState';
import { ErrorState } from '@/components/ui/ErrorState';
import { LoadingView } from '@/components/ui/LoadingView';
import { ReasonSheet } from '@/components/ui/ReasonSheet';
import { ADMIN_KEY, usePagedList } from '@/hooks/useAdmin';
import { useToast } from '@/hooks/useToast';
import { formatDateTime } from '@/lib/format';
import { colors } from '@/lib/theme';
import type { AdminVerification } from '@/lib/types';
import { ApiError } from '@/services/api';
import { adminService } from '@/services/admin';

/** Demandes de badge « vendeur vérifié » : l'admin consulte la pièce (lien signé, journalisé) puis accepte ou refuse. */
export default function AdminVerificationsScreen() {
  const queryClient = useQueryClient();
  const toast = useToast();
  const [rejectTarget, setRejectTarget] = useState<AdminVerification | null>(null);
  const [busy, setBusy] = useState<string | null>(null);

  const list = usePagedList<AdminVerification>('verifications', (page) => adminService.verifications({ page, status: 'pending' }), {});

  const done = (message: string) => {
    void queryClient.invalidateQueries({ queryKey: ADMIN_KEY });
    toast.show({ message, icon: 'checkmark-circle', iconColor: '#22c55e' });
  };

  async function viewDocument(v: AdminVerification) {
    setBusy(v.id);
    try {
      await Linking.openURL(await adminService.verificationDocument(v.id));
    } catch (e) {
      toast.show({ message: e instanceof ApiError ? e.message : 'Pièce introuvable.', icon: 'alert-circle' });
    } finally {
      setBusy(null);
    }
  }

  return (
    <View className="flex-1 bg-white">
      <Stack.Screen options={{ title: 'Vérifications' }} />

      {list.isLoading ? (
        <LoadingView />
      ) : list.isError ? (
        <ErrorState message={list.error?.message ?? 'Impossible de charger les demandes.'} onRetry={() => void list.refetch()} />
      ) : list.items.length === 0 ? (
        <EmptyState icon="shield-checkmark-outline" title="Aucune demande" message="Aucune vérification en attente." />
      ) : (
        <FlatList
          data={list.items}
          keyExtractor={(v) => v.id}
          contentContainerClassName="gap-3 p-4"
          refreshControl={<RefreshControl refreshing={list.isRefetching} onRefresh={() => void list.refetch()} tintColor={colors.brand} />}
          renderItem={({ item: v }) => (
            <View className="gap-3 rounded-2xl border border-line p-3">
              <View className="gap-0.5">
                <Text className="text-base font-semibold text-ink">{v.full_name}</Text>
                <Text className="text-sm text-muted" selectable>{v.email} · {v.phone}</Text>
                {v.verification_submitted_at ? <Text className="text-xs text-muted">Demandé le {formatDateTime(v.verification_submitted_at)}</Text> : null}
              </View>
              <Button title="Voir la pièce d’identité" size="sm" variant="secondary" icon="document-outline" loading={busy === v.id} onPress={() => void viewDocument(v)} />
              <View className="flex-row gap-2">
                <View className="flex-1">
                  <Button
                    title="Accepter"
                    size="sm"
                    accessibilityLabelOverride={`Accepter la vérification de ${v.full_name}`}
                    onPress={async () => {
                      try {
                        await adminService.approveVerification(v.id);
                        done('Vendeur vérifié');
                      } catch (e) {
                        toast.show({ message: e instanceof ApiError ? e.message : 'Action impossible.', icon: 'alert-circle' });
                      }
                    }}
                  />
                </View>
                <View className="flex-1">
                  <Button title="Refuser" size="sm" variant="danger" accessibilityLabelOverride={`Refuser la vérification de ${v.full_name}`} onPress={() => setRejectTarget(v)} />
                </View>
              </View>
            </View>
          )}
          ListFooterComponent={<LoadMore visible={!!list.hasNextPage} loading={list.isFetchingNextPage} onPress={() => void list.fetchNextPage()} />}
        />
      )}

      <ReasonSheet
        visible={!!rejectTarget}
        title="Refuser cette vérification ?"
        message="Le vendeur verra votre motif et pourra renvoyer une photo. La pièce est supprimée."
        confirmLabel="Refuser"
        destructive
        reasonLabel="Motif du refus"
        onClose={() => setRejectTarget(null)}
        onSubmit={async (reason) => {
          if (!rejectTarget) return;
          await adminService.rejectVerification(rejectTarget.id, reason);
          setRejectTarget(null);
          done('Vérification refusée');
        }}
      />
    </View>
  );
}
