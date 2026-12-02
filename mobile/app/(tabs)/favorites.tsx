import { router } from 'expo-router';
import { FlatList, RefreshControl, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';

import { ItemGridCard } from '@/components/items/ItemGridCard';
import { EmptyState } from '@/components/ui/EmptyState';
import { ErrorState } from '@/components/ui/ErrorState';
import { LoadingView } from '@/components/ui/LoadingView';
import { ScreenHeader } from '@/components/ui/ScreenHeader';
import { useWishlist } from '@/hooks/useWishlist';
import { colors } from '@/lib/theme';

export default function FavoritesScreen() {
  const { data, isLoading, isError, error, refetch, isRefetching } = useWishlist();

  if (isLoading) return <LoadingView />;
  if (isError || !data) return <ErrorState message={error?.message ?? 'Impossible de charger vos favoris.'} onRetry={() => void refetch()} />;

  return (
    <SafeAreaView edges={['top']} className="flex-1 bg-white">
      <ScreenHeader
        title="Favoris"
        subtitle={data.length > 0 ? `${data.length} ${data.length > 1 ? 'articles' : 'article'}` : undefined}
      />

      {data.length === 0 ? (
        <EmptyState
          icon="heart-outline"
          title="Aucun favori pour l’instant"
          message="Glissez un article vers la droite, ou touchez le cœur, pour le retrouver ici."
          actionLabel="Commencer à swiper"
          onAction={() => router.navigate('/feed')}
        />
      ) : (
        <FlatList
          data={data}
          keyExtractor={(item) => item.id}
          numColumns={2}
          columnWrapperClassName="gap-3"
          contentContainerClassName="gap-4 px-4 pb-6"
          refreshControl={<RefreshControl refreshing={isRefetching} onRefresh={() => void refetch()} tintColor={colors.brand} />}
          renderItem={({ item }) => (
            <ItemGridCard item={item} onPress={() => router.push({ pathname: '/item/[id]', params: { id: item.id } })} />
          )}
          ListFooterComponent={<View className="h-2" />}
        />
      )}
    </SafeAreaView>
  );
}
