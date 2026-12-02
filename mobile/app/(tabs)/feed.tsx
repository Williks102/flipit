import { Ionicons } from '@expo/vector-icons';
import { useQueryClient } from '@tanstack/react-query';
import { router, useLocalSearchParams } from 'expo-router';
import { useEffect, useRef } from 'react';
import { Pressable, Text, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';

import { ActionButtons } from '@/components/swipe/ActionButtons';
import { SwipeDeck, type SwipeDeckHandle } from '@/components/swipe/SwipeDeck';
import { Button } from '@/components/ui/Button';
import { EmptyState } from '@/components/ui/EmptyState';
import { ErrorState } from '@/components/ui/ErrorState';
import { LoadingView } from '@/components/ui/LoadingView';
import { ScreenHeader } from '@/components/ui/ScreenHeader';
import { useFeed } from '@/hooks/useFeed';
import { usePrefetchImages } from '@/hooks/usePrefetchImages';
import { useToast } from '@/hooks/useToast';
import { WISHLIST_KEY } from '@/hooks/useWishlist';
import type { Item } from '@/lib/types';
import type { SwipeAction } from '@/lib/swipe';
import { colors } from '@/lib/theme';

export default function FeedScreen() {
  const params = useLocalSearchParams<{ collection_slug?: string; category_slug?: string; title?: string }>();
  const filters = { collection_slug: params.collection_slug, category_slug: params.category_slug };
  const hasFilter = !!(filters.collection_slug || filters.category_slug);

  const queryClient = useQueryClient();
  const toast = useToast();


  // Une fois le swipe enregistré : favoris et compteurs d'Explore changent
  const feed = useFeed(filters, {
    onSwipeSaved: (action) => {
      if (action === 'pass') {
        void queryClient.invalidateQueries({ queryKey: ['explore'] });
        return;
      }
      void queryClient.invalidateQueries({ queryKey: WISHLIST_KEY });
      void queryClient.invalidateQueries({ queryKey: ['explore'] });
    },
  });
  usePrefetchImages(feed.deck);
  const deckRef = useRef<SwipeDeckHandle>(null);

  // Retour visuel immédiat (l'envoi réseau, lui, se fait en arrière-plan)
  const handleSwipe = (item: Item, action: SwipeAction) => {
    feed.swipe(item, action);
    if (action === 'like') {
      toast.show({
        message: 'Ajouté à vos favoris',
        icon: 'heart',
        iconColor: '#22c55e',
        actionLabel: 'Voir',
        onAction: () => router.navigate('/favorites'),
      });
    } else if (action === 'super_like') {
      toast.show({ message: 'Super like envoyé', icon: 'star', iconColor: '#38bdf8' });
    }
  };

  useEffect(() => {
    if (!feed.notice) return;
    toast.show({ message: feed.notice, icon: 'information-circle' });
    feed.dismissNotice();
  }, [feed.notice]); // eslint-disable-line react-hooks/exhaustive-deps

  useEffect(() => {
    if (!feed.syncFailed) return;
    toast.show({ message: 'Connexion instable : certains swipes n’ont pas pu être enregistrés.', icon: 'cloud-offline-outline', duration: 4500 });
    feed.dismissSyncError();
  }, [feed.syncFailed]); // eslint-disable-line react-hooks/exhaustive-deps

  const clearFilter = () => router.setParams({ collection_slug: undefined, category_slug: undefined, title: undefined });

  if (feed.status === 'error') {
    return <ErrorState message={feed.errorMessage ?? 'Impossible de charger les articles.'} onRetry={feed.retry} />;
  }

  const isEmpty = feed.status === 'ready' && feed.deck.length === 0;

  return (
    <SafeAreaView edges={['top']} className="flex-1 bg-white">
      <ScreenHeader
        right={
          hasFilter ? (
            <Pressable
              onPress={clearFilter}
              accessibilityRole="button"
              accessibilityLabel="Retirer le filtre"
              className="max-w-[55%] flex-row items-center gap-1.5 rounded-full bg-brand-soft px-3 py-1.5">
              <Text className="flex-shrink text-sm font-semibold text-brand" numberOfLines={1}>
                {params.title ?? 'Filtre actif'}
              </Text>
              <Ionicons name="close-circle" size={16} color={colors.brand} />
            </Pressable>
          ) : undefined
        }
      />

      {feed.status === 'loading' ? (
        <LoadingView />
      ) : isEmpty ? (
        <View className="flex-1">
          <EmptyState
            icon="checkmark-done-circle-outline"
            title="Vous avez tout vu !"
            message="Plus d’articles pour le moment. Revenez plus tard ou explorez une autre catégorie."
            actionLabel="Explorer"
            onAction={() => router.navigate('/explore')}
          />
          {hasFilter ? (
            <View className="items-center pb-8">
              <View className="w-56">
                <Button title="Tout voir" variant="secondary" onPress={clearFilter} />
              </View>
            </View>
          ) : null}
        </View>
      ) : (
        <View className="flex-1">
          <SwipeDeck
            ref={deckRef}
            items={feed.deck}
            onSwipe={handleSwipe}
            onOpen={(item) => router.push({ pathname: '/item/[id]', params: { id: item.id } })}
          />
          {/* Boutons posés sur la carte, fixes pendant le swipe */}
          <ActionButtons
            canRewind={feed.canRewind}
            onRewind={feed.rewind}
            onPass={() => deckRef.current?.swipe('pass')}
            onSuperLike={() => deckRef.current?.swipe('super_like')}
            onLike={() => deckRef.current?.swipe('like')}
          />
        </View>
      )}
    </SafeAreaView>
  );
}
