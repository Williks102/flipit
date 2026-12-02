import { useQueryClient } from '@tanstack/react-query';
import { Stack } from 'expo-router';
import { useState } from 'react';
import { FlatList, Pressable, RefreshControl, Switch, Text, View } from 'react-native';

import { Button } from '@/components/ui/Button';
import { ErrorState } from '@/components/ui/ErrorState';
import { LoadingView } from '@/components/ui/LoadingView';
import { ReasonSheet } from '@/components/ui/ReasonSheet';
import { ADMIN_KEY, useAdminCategories } from '@/hooks/useAdmin';
import { useToast } from '@/hooks/useToast';
import { colors } from '@/lib/theme';
import type { AdminCategory } from '@/lib/types';
import { ApiError } from '@/services/api';
import { adminService } from '@/services/admin';

export default function AdminCategoriesScreen() {
  const queryClient = useQueryClient();
  const toast = useToast();
  const { data, isLoading, isError, error, refetch, isRefetching } = useAdminCategories();
  const [renaming, setRenaming] = useState<AdminCategory | null>(null);
  const [adding, setAdding] = useState(false);

  const refresh = () => {
    void queryClient.invalidateQueries({ queryKey: ADMIN_KEY });
    void queryClient.invalidateQueries({ queryKey: ['explore'] });
  };

  async function toggle(category: AdminCategory, active: boolean) {
    try {
      await adminService.updateCategory(category.id, { is_active: active });
      refresh();
    } catch (e) {
      toast.show({ message: e instanceof ApiError ? e.message : 'Action impossible.', icon: 'alert-circle', iconColor: '#f87171' });
    }
  }

  return (
    <View className="flex-1 bg-white">
      <Stack.Screen options={{ title: 'Catégories' }} />

      {isLoading ? (
        <LoadingView />
      ) : isError || !data ? (
        <ErrorState message={error?.message ?? 'Impossible de charger les catégories.'} onRetry={() => void refetch()} />
      ) : (
        <FlatList
          data={data}
          keyExtractor={(category) => String(category.id)}
          contentContainerClassName="gap-3 p-4 pb-8"
          refreshControl={<RefreshControl refreshing={isRefetching} onRefresh={() => void refetch()} tintColor={colors.brand} />}
          ListHeaderComponent={
            <View className="pb-1">
              <Button title="Nouvelle catégorie" icon="add-circle-outline" onPress={() => setAdding(true)} />
            </View>
          }
          ListFooterComponent={<Text className="px-1 pt-1 text-xs text-muted">Une catégorie désactivée disparaît d’Explore et ne peut plus recevoir d’articles ; ceux qui y sont déjà restent visibles.</Text>}
          renderItem={({ item: category }) => (
            <View className={`flex-row items-center gap-3 rounded-2xl border p-3 ${category.is_active ? 'border-line' : 'border-line bg-surface'}`}>
              <Pressable accessibilityRole="button" accessibilityLabel={`Renommer ${category.name}`} onPress={() => setRenaming(category)} className="flex-1 gap-0.5">
                <Text className={`text-base font-semibold ${category.is_active ? 'text-ink' : 'text-muted'}`}>{category.name}</Text>
                <Text className="text-xs text-muted">
                  {category.items_count} article(s) · {category.is_active ? 'visible' : 'masquée'}
                </Text>
              </Pressable>
              <Switch
                accessibilityLabel={`${category.name} visible`}
                value={category.is_active}
                onValueChange={(value) => void toggle(category, value)}
                trackColor={{ true: colors.brand, false: colors.line }}
              />
            </View>
          )}
        />
      )}

      <ReasonSheet
        visible={!!renaming}
        title="Renommer la catégorie"
        confirmLabel="Enregistrer"
        reasonLabel="Nom"
        initialValue={renaming?.name ?? ''}
        minLength={2}
        onClose={() => setRenaming(null)}
        onSubmit={async (name) => {
          if (!renaming) return;
          await adminService.updateCategory(renaming.id, { name });
          refresh();
          setRenaming(null);
        }}
      />
      <ReasonSheet
        visible={adding}
        title="Nouvelle catégorie"
        confirmLabel="Créer"
        reasonLabel="Nom"
        minLength={2}
        onClose={() => setAdding(false)}
        onSubmit={async (name) => {
          await adminService.createCategory(name);
          refresh();
          setAdding(false);
          toast.show({ message: 'Catégorie créée', icon: 'checkmark-circle', iconColor: '#22c55e' });
        }}
      />
    </View>
  );
}
