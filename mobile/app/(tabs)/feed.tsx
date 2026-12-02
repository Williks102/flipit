import { Ionicons } from '@expo/vector-icons';
import { router, useLocalSearchParams } from 'expo-router';
import { useEffect, useRef } from 'react';
import { ActivityIndicator, Pressable, Text, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';

import { ActionButtons } from '@/components/swipe/ActionButtons';
import { SwipeDeck, type SwipeDeckHandle } from '@/components/swipe/SwipeDeck';
import { Button } from '@/components/ui/Button';
import { ErrorState } from '@/components/ui/ErrorState';
import { useFeed } from '@/hooks/useFeed';
import { usePrefetchImages } from '@/hooks/usePrefetchImages';

export default function FeedScreen() {
  const params = useLocalSearchParams<{ collection_slug?: string; category_slug?: string; title?: string }>();
  const filters = { collection_slug: params.collection_slug, category_slug: params.category_slug };
  const hasFilter = !!(filters.collection_slug || filters.category_slug);

  const feed = useFeed(filters);
  usePrefetchImages(feed.deck);
  const deckRef = useRef<SwipeDeckHandle>(null);

  // Les messages (rewind refusé, envoi en échec) disparaissent d'eux-mêmes
  useEffect(() => {
    if (!feed.notice) return;
    const timer = setTimeout(feed.dismissNotice, 3500);
    return () => clearTimeout(timer);
  }, [feed.notice, feed.dismissNotice]);

  const clearFilter = () => router.setParams({ collection_slug: undefined, category_slug: undefined, title: undefined });

  if (feed.status === 'error') {
    return <ErrorState message={feed.errorMessage ?? 'Impossible de charger les articles.'} onRetry={feed.retry} />;
  }

  const isEmpty = feed.status === 'ready' && feed.deck.length === 0;

  return (
    <SafeAreaView edges={['top']} className="flex-1 bg-white">
      <View className="flex-row items-center justify-between px-4 pb-2 pt-2">
        <Text className="text-3xl font-extrabold text-brand">Flipit</Text>
        {hasFilter ? (
          <Pressable
            onPress={clearFilter}
            accessibilityRole="button"
            accessibilityLabel="Retirer le filtre"
            className="flex-row items-center gap-1.5 rounded-full bg-brand/10 px-3 py-1.5">
            <Text className="text-sm font-semibold text-brand" numberOfLines={1}>
              {params.title ?? 'Filtre actif'}
            </Text>
            <Ionicons name="close-circle" size={16} color="#ff5a3c" />
          </Pressable>
        ) : null}
      </View>

      {feed.status === 'loading' ? (
        <View className="flex-1 items-center justify-center">
          <ActivityIndicator size="large" color="#ff5a3c" />
        </View>
      ) : isEmpty ? (
        <View className="flex-1 items-center justify-center gap-4 p-8">
          <Ionicons name="checkmark-circle-outline" size={64} color="#9ca3af" />
          <Text className="text-center text-xl font-bold text-ink">Vous avez tout vu !</Text>
          <Text className="text-center text-base text-muted">
            Plus d’articles pour le moment. Revenez plus tard ou explorez une autre catégorie.
          </Text>
          <View className="w-56 gap-3">
            {hasFilter ? <Button title="Tout voir" onPress={clearFilter} /> : null}
            <Button title="Explorer" variant="secondary" onPress={() => router.navigate('/explore')} />
          </View>
        </View>
      ) : (
        <>
          <SwipeDeck
            ref={deckRef}
            items={feed.deck}
            onSwipe={feed.swipe}
            onOpen={(item) => router.push({ pathname: '/item/[id]', params: { id: item.id } })}
          />
          <ActionButtons
            canRewind={feed.canRewind}
            onRewind={feed.rewind}
            onPass={() => deckRef.current?.swipe('pass')}
            onSuperLike={() => deckRef.current?.swipe('super_like')}
            onLike={() => deckRef.current?.swipe('like')}
          />
        </>
      )}

      {feed.notice || feed.syncFailed ? (
        <Pressable
          onPress={feed.notice ? feed.dismissNotice : feed.dismissSyncError}
          accessibilityRole="alert"
          className="absolute bottom-24 left-4 right-4 rounded-xl bg-ink px-4 py-3">
          <Text className="text-center text-sm text-white">
            {feed.notice ?? 'Connexion instable : certains swipes n’ont pas pu être enregistrés.'}
          </Text>
        </Pressable>
      ) : null}
    </SafeAreaView>
  );
}
