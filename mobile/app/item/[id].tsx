import { Ionicons } from '@expo/vector-icons';
import { Image } from 'expo-image';
import { router, Stack, useLocalSearchParams } from 'expo-router';
import { useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { FlatList, Pressable, ScrollView, Text, View, useWindowDimensions } from 'react-native';

import { OfferSheet } from '@/components/chat/OfferSheet';
import { Avatar } from '@/components/ui/Avatar';
import { Button } from '@/components/ui/Button';
import { ErrorState } from '@/components/ui/ErrorState';
import { LoadingView } from '@/components/ui/LoadingView';
import { ReportSheet } from '@/components/ui/ReportSheet';
import { useAuth } from '@/hooks/useAuth';
import { CONVERSATIONS_KEY } from '@/hooks/useConversations';
import { useItem } from '@/hooks/useItem';
import { useToast } from '@/hooks/useToast';
import { CONDITION_LABELS, formatPrice } from '@/lib/format';
import { colors } from '@/lib/theme';
import { ApiError } from '@/services/api';
import { chatService } from '@/services/chat';

export default function ItemScreen() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const { data: item, isLoading, isError, error, refetch } = useItem(id);
  const { width } = useWindowDimensions();
  const [page, setPage] = useState(0);
  const { user } = useAuth();
  const toast = useToast();
  const queryClient = useQueryClient();
  const [offerOpen, setOfferOpen] = useState(false);
  const [reportOpen, setReportOpen] = useState(false);
  const [opening, setOpening] = useState(false);

  if (isLoading) {
    return (
      <>
        <Stack.Screen options={{ title: '' }} />
        <LoadingView />
      </>
    );
  }

  if (isError || !item) {
    return (
      <View className="flex-1 bg-white">
        <Stack.Screen options={{ title: '' }} />
        <ErrorState message={error?.message ?? 'Article introuvable.'} onRetry={() => void refetch()} />
      </View>
    );
  }

  const imageHeight = width * 1.25;
  const details: [string, string][] = [
    ['État', CONDITION_LABELS[item.condition]],
    ...(item.size ? [['Taille', item.size] as [string, string]] : []),
    ...(item.brand ? [['Marque', item.brand] as [string, string]] : []),
    ['Lieu', [item.commune, item.city].filter(Boolean).join(', ')],
  ];

  const isOwnItem = item.seller?.id === user?.id;

  /** Ouvre (ou retrouve) la conversation avec le vendeur et y envoie éventuellement un premier message. */
  async function contactSeller(afterOpen?: (conversationId: string) => Promise<void>) {
    const conversation = await chatService.open(item!.id);
    queryClient.setQueryData(['conversation', conversation.id], conversation);
    if (afterOpen) await afterOpen(conversation.id);
    void queryClient.invalidateQueries({ queryKey: CONVERSATIONS_KEY });
    router.push({ pathname: '/chat/[id]', params: { id: conversation.id } });
  }

  async function openChat() {
    setOpening(true);
    try {
      await contactSeller();
    } catch (error) {
      toast.show({ message: error instanceof ApiError ? error.message : 'Impossible d’ouvrir la conversation.', icon: 'alert-circle', iconColor: '#f87171' });
    } finally {
      setOpening(false);
    }
  }

  return (
    <View className="flex-1 bg-white">
    <ScrollView className="flex-1 bg-white" contentContainerClassName="pb-6">
      <Stack.Screen options={{ title: item.title }} />

      <View>
        <FlatList
          data={item.images}
          keyExtractor={(image) => image.public_id}
          horizontal
          pagingEnabled
          showsHorizontalScrollIndicator={false}
          onMomentumScrollEnd={(event) => setPage(Math.round(event.nativeEvent.contentOffset.x / width))}
          renderItem={({ item: image }) => (
            <Image source={{ uri: image.full_url }} contentFit="cover" style={{ width, height: imageHeight }} />
          )}
        />
        {item.images.length > 1 ? (
          <View className="absolute bottom-3 left-0 right-0 flex-row justify-center gap-1.5">
            {item.images.map((image, index) => (
              <View key={image.public_id} className={`h-2 w-2 rounded-full ${index === page ? 'bg-white' : 'bg-white/50'}`} />
            ))}
          </View>
        ) : null}
      </View>

      <View className="gap-4 p-4">
        <View className="gap-1">
          <Text className="text-3xl font-extrabold text-brand">{formatPrice(item.price, item.currency)}</Text>
          <Text className="text-xl font-bold text-navy">{item.title}</Text>
        </View>

        <View className="gap-2 rounded-2xl bg-surface p-4">
          {details.map(([label, value]) => (
            <View key={label} className="flex-row justify-between gap-4">
              <Text className="text-muted">{label}</Text>
              <Text className="flex-shrink font-medium text-ink">{value}</Text>
            </View>
          ))}
        </View>

        {item.tags.length > 0 ? (
          <View className="flex-row flex-wrap gap-2">
            {item.tags.map((tag) => (
              <Text key={tag} className="rounded-full bg-brand-soft px-3 py-1 text-sm font-medium text-brand">
                #{tag}
              </Text>
            ))}
          </View>
        ) : null}

        {item.description ? <Text className="text-base leading-6 text-ink">{item.description}</Text> : null}

        {item.seller ? (
          <Pressable
            accessibilityRole="button"
            accessibilityLabel={`Voir le profil de ${item.seller.full_name}`}
            onPress={() => router.push({ pathname: '/users/[id]', params: { id: item.seller!.id } })}
            className="flex-row items-center gap-3 rounded-2xl border border-line p-4 active:bg-surface">
            <Avatar name={item.seller.full_name} uri={item.seller.avatar_url} size={48} />
            <View className="flex-1">
              <View className="flex-row items-center gap-1">
                <Text className="flex-shrink text-base font-semibold text-ink">{item.seller.full_name}</Text>
                {item.seller.is_verified ? <Ionicons name="checkmark-circle" size={16} color={colors.brand} accessibilityLabel="Vendeur vérifié" /> : null}
              </View>
              <Text className="text-sm text-muted">{[item.seller.commune, item.seller.city].filter(Boolean).join(', ')}</Text>
            </View>
            <View className="flex-row items-center gap-1">
              <Ionicons name="star" size={16} color={colors.star} />
              <Text className="font-semibold text-ink">{item.seller.rating}</Text>
            </View>
          </Pressable>
        ) : null}

        {!isOwnItem ? <Button title="Signaler cet article" variant="ghost" size="sm" icon="flag-outline" onPress={() => setReportOpen(true)} /> : null}
      </View>
    </ScrollView>

    <View className="gap-2 border-t border-line bg-white px-4 py-3">
      {isOwnItem ? (
        <View className="gap-2">
          <Text className="text-center text-sm text-muted">C’est votre article.</Text>
          {item.status === 'available' ? (
            <Button title="Modifier ou supprimer" icon="create-outline" variant="secondary" onPress={() => router.push({ pathname: '/edit-item/[id]', params: { id: item.id } })} />
          ) : null}
        </View>
      ) : item.status !== 'available' ? (
        <Text className="text-center text-sm text-muted">Cet article n’est plus disponible.</Text>
      ) : (
        <View className="gap-2">
          <Button
            title={`Acheter · ${formatPrice(item.price, item.currency)}`}
            icon="bag-handle-outline"
            onPress={() => router.push({ pathname: '/checkout/[itemId]', params: { itemId: item.id } })}
            disabled={opening}
          />
          <View className="flex-row gap-3">
            <View className="flex-1">
              <Button title="Discuter" icon="chatbubble-ellipses-outline" variant="secondary" size="sm" onPress={openChat} loading={opening} />
            </View>
            <View className="flex-1">
              <Button title="Faire une offre" icon="pricetag-outline" variant="secondary" size="sm" onPress={() => setOfferOpen(true)} disabled={opening} />
            </View>
          </View>
        </View>
      )}
    </View>

    <ReportSheet
      visible={reportOpen}
      targetType="item"
      targetId={item.id}
      onClose={() => setReportOpen(false)}
      onDone={(message) => {
        setReportOpen(false);
        toast.show({ message, icon: 'checkmark-circle', iconColor: '#22c55e' });
      }}
    />

    <OfferSheet
      visible={offerOpen}
      itemTitle={item.title}
      price={item.price}
      currency={item.currency}
      onClose={() => setOfferOpen(false)}
      onSubmit={async (amount) => {
        await contactSeller((conversationId) =>
          chatService.send(conversationId, { type: 'offer', offer_amount: amount }).then(() => undefined),
        );
        setOfferOpen(false);
      }}
    />
    </View>
  );
}
