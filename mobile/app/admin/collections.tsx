import { useQueryClient } from '@tanstack/react-query';
import { Image } from 'expo-image';
import { router, Stack } from 'expo-router';
import { useState } from 'react';
import { FlatList, RefreshControl, Switch, Text, View } from 'react-native';

import { Badge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { EmptyState } from '@/components/ui/EmptyState';
import { ErrorState } from '@/components/ui/ErrorState';
import { LoadingView } from '@/components/ui/LoadingView';
import { ReasonSheet } from '@/components/ui/ReasonSheet';
import { ADMIN_KEY, useAdminCollections } from '@/hooks/useAdmin';
import { useToast } from '@/hooks/useToast';
import { colors } from '@/lib/theme';
import type { AdminCollection } from '@/lib/types';
import { ApiError } from '@/services/api';
import { adminService } from '@/services/admin';

export default function AdminCollectionsScreen() {
  const queryClient = useQueryClient();
  const toast = useToast();
  const { data, isLoading, isError, error, refetch, isRefetching } = useAdminCollections();
  const [target, setTarget] = useState<AdminCollection | null>(null);

  const refresh = () => {
    void queryClient.invalidateQueries({ queryKey: ADMIN_KEY });
    void queryClient.invalidateQueries({ queryKey: ['explore'] });
  };

  async function toggleFeatured(collection: AdminCollection, featured: boolean) {
    try {
      await adminService.updateCollection(collection.id, { is_featured: featured });
      refresh();
    } catch (e) {
      toast.show({ message: e instanceof ApiError ? e.message : 'Action impossible.', icon: 'alert-circle', iconColor: '#f87171' });
    }
  }

  return (
    <View className="flex-1 bg-white">
      <Stack.Screen options={{ title: 'Collections Explore' }} />

      {isLoading ? (
        <LoadingView />
      ) : isError || !data ? (
        <ErrorState message={error?.message ?? 'Impossible de charger les collections.'} onRetry={() => void refetch()} />
      ) : (
        <FlatList
          data={data}
          keyExtractor={(collection) => String(collection.id)}
          contentContainerClassName="gap-3 p-4 pb-8"
          refreshControl={<RefreshControl refreshing={isRefetching} onRefresh={() => void refetch()} tintColor={colors.brand} />}
          ListHeaderComponent={
            <View className="pb-1">
              <Button title="Nouvelle collection" icon="add-circle-outline" onPress={() => router.push('/admin/collection-form')} />
            </View>
          }
          ListEmptyComponent={<EmptyState icon="images-outline" title="Aucune collection" message="Créez une bannière thématique (ex. « Pépites à moins de 10 000 FCFA ») pour l’écran Explore." />}
          renderItem={({ item: collection }) => (
            <View className="overflow-hidden rounded-2xl border border-line">
              <View className="h-24 justify-end" style={{ backgroundColor: collection.theme_color }}>
                <Image source={{ uri: collection.banner_image_url }} contentFit="cover" style={{ position: 'absolute', top: 0, left: 0, right: 0, bottom: 0 }} />
                <View className="bg-black/35 p-3">
                  <Text className="text-base font-bold text-white" numberOfLines={1}>
                    {collection.title}
                  </Text>
                </View>
              </View>
              <View className="gap-3 p-3">
                <View className="flex-row items-center justify-between gap-2">
                  <View className="flex-row gap-2">
                    <Badge text={collection.is_featured ? 'À la une' : 'Masquée'} tone={collection.is_featured ? 'success' : 'neutral'} />
                    {collection.is_expired ? <Badge text="Expirée" tone="warning" /> : null}
                  </View>
                  <Switch
                    accessibilityLabel={`${collection.title} à la une`}
                    value={collection.is_featured}
                    onValueChange={(value) => void toggleFeatured(collection, value)}
                    trackColor={{ true: colors.brand, false: colors.line }}
                  />
                </View>
                <View className="flex-row gap-2">
                  <View className="flex-1">
                    <Button title="Modifier" size="sm" variant="secondary" accessibilityLabelOverride={`Modifier ${collection.title}`} onPress={() => router.push({ pathname: '/admin/collection-form', params: { id: String(collection.id) } })} />
                  </View>
                  <View className="flex-1">
                    <Button title="Supprimer" size="sm" variant="danger" accessibilityLabelOverride={`Supprimer ${collection.title}`} onPress={() => setTarget(collection)} />
                  </View>
                </View>
              </View>
            </View>
          )}
        />
      )}

      <ReasonSheet
        visible={!!target}
        title="Supprimer cette collection ?"
        message={`« ${target?.title ?? ''} » disparaîtra d’Explore. Les articles ne sont pas touchés.`}
        confirmLabel="Supprimer"
        destructive
        requireReason={false}
        onClose={() => setTarget(null)}
        onSubmit={async () => {
          if (!target) return;
          await adminService.deleteCollection(target.id);
          refresh();
          toast.show({ message: 'Collection supprimée', icon: 'checkmark-circle', iconColor: '#22c55e' });
          setTarget(null);
        }}
      />
    </View>
  );
}

