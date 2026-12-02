import { router } from 'expo-router';
import { RefreshControl, ScrollView, Text, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';

import { CategoryGrid } from '@/components/explore/CategoryGrid';
import { CollectionBanner } from '@/components/explore/CollectionBanner';
import { Button } from '@/components/ui/Button';
import { ErrorState } from '@/components/ui/ErrorState';
import { LoadingView } from '@/components/ui/LoadingView';
import { ScreenHeader } from '@/components/ui/ScreenHeader';
import { useExplore } from '@/hooks/useExplore';
import { colors } from '@/lib/theme';

export default function ExploreScreen() {
  const { data, isLoading, isError, error, refetch, isRefetching } = useExplore();

  if (isLoading) return <LoadingView />;

  if (isError || !data) {
    return <ErrorState message={error?.message ?? 'Impossible de charger Explore.'} onRetry={() => void refetch()} />;
  }

  return (
    <SafeAreaView edges={['top']} className="flex-1 bg-white">
      <ScrollView
        contentContainerClassName="gap-6 pb-6"
        refreshControl={<RefreshControl refreshing={isRefetching} onRefresh={() => void refetch()} tintColor={colors.brand} />}>
        <ScreenHeader
          subtitle="Choisissez un univers, puis swipez"
          right={
            <View>
              <Button title="Vendre" icon="add-circle-outline" size="sm" onPress={() => router.push('/sell')} />
            </View>
          }
        />

        {data.featured_collections.length > 0 ? (
          <View className="gap-3">
            <Text className="px-4 text-lg font-bold text-navy">À la une</Text>
            <ScrollView horizontal showsHorizontalScrollIndicator={false} style={{ flexGrow: 0 }} contentContainerClassName="gap-3 px-4">
              {data.featured_collections.map((collection) => (
                <CollectionBanner
                  key={collection.id}
                  collection={collection}
                  onPress={() => router.navigate({ pathname: '/feed', params: { collection_slug: collection.slug, title: collection.title } })}
                />
              ))}
            </ScrollView>
          </View>
        ) : null}

        <View className="gap-3 px-4">
          <Text className="text-lg font-bold text-navy">Catégories</Text>
          {data.categories.length > 0 ? (
            <CategoryGrid
              categories={data.categories}
              onPress={(category) => router.navigate({ pathname: '/feed', params: { category_slug: category.slug, title: category.name } })}
            />
          ) : (
            <Text className="text-muted">Aucune catégorie pour le moment.</Text>
          )}
        </View>
      </ScrollView>
    </SafeAreaView>
  );
}
