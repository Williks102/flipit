import { router, Stack } from 'expo-router';
import { FlatList, RefreshControl, View } from 'react-native';

import { ItemRow } from '@/components/items/ItemRow';
import { EmptyState } from '@/components/ui/EmptyState';
import { ErrorState } from '@/components/ui/ErrorState';
import { LoadingView } from '@/components/ui/LoadingView';
import { useMyItems } from '@/hooks/useMyItems';
import { colors } from '@/lib/theme';

export default function MyItemsScreen() {
  const { data, isLoading, isError, error, refetch, isRefetching } = useMyItems();

  return (
    <View className="flex-1 bg-white">
      <Stack.Screen options={{ title: 'Mes articles' }} />

      {isLoading ? (
        <LoadingView />
      ) : isError || !data ? (
        <ErrorState message={error?.message ?? 'Impossible de charger vos articles.'} onRetry={() => void refetch()} />
      ) : data.length === 0 ? (
        <EmptyState
          icon="pricetags-outline"
          title="Rien en vente pour l’instant"
          message="Les articles que vous mettrez en vente apparaîtront ici, avec leur statut. La publication depuis l’application arrive bientôt."
        />
      ) : (
        <FlatList
          data={data}
          keyExtractor={(item) => item.id}
          contentContainerClassName="gap-3 p-4"
          refreshControl={<RefreshControl refreshing={isRefetching} onRefresh={() => void refetch()} tintColor={colors.brand} />}
          renderItem={({ item }) => (
            <ItemRow item={item} onPress={() => router.push({ pathname: '/item/[id]', params: { id: item.id } })} />
          )}
        />
      )}
    </View>
  );
}
