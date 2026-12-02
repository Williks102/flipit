import { Ionicons } from '@expo/vector-icons';
import { Image } from 'expo-image';
import { Stack, useLocalSearchParams } from 'expo-router';
import { useState } from 'react';
import { ActivityIndicator, FlatList, ScrollView, Text, View, useWindowDimensions } from 'react-native';

import { ErrorState } from '@/components/ui/ErrorState';
import { useItem } from '@/hooks/useItem';
import { CONDITION_LABELS, formatPrice } from '@/lib/format';

export default function ItemScreen() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const { data: item, isLoading, isError, error, refetch } = useItem(id);
  const { width } = useWindowDimensions();
  const [page, setPage] = useState(0);

  if (isLoading) {
    return (
      <View className="flex-1 items-center justify-center bg-white">
        <Stack.Screen options={{ title: '' }} />
        <ActivityIndicator size="large" color="#ff5a3c" />
      </View>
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

  return (
    <ScrollView className="flex-1 bg-white" contentContainerClassName="pb-10">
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
          <Text className="text-xl font-bold text-ink">{item.title}</Text>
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
              <Text key={tag} className="rounded-full bg-brand/10 px-3 py-1 text-sm font-medium text-brand">
                #{tag}
              </Text>
            ))}
          </View>
        ) : null}

        {item.description ? <Text className="text-base leading-6 text-ink">{item.description}</Text> : null}

        {item.seller ? (
          <View className="flex-row items-center gap-3 rounded-2xl border border-line p-4">
            <View className="h-12 w-12 items-center justify-center rounded-full bg-brand/10">
              <Text className="text-xl font-bold text-brand">{item.seller.full_name.charAt(0).toUpperCase()}</Text>
            </View>
            <View className="flex-1">
              <Text className="text-base font-semibold text-ink">{item.seller.full_name}</Text>
              <Text className="text-sm text-muted">{[item.seller.commune, item.seller.city].filter(Boolean).join(', ')}</Text>
            </View>
            <View className="flex-row items-center gap-1">
              <Ionicons name="star" size={16} color="#facc15" />
              <Text className="font-semibold text-ink">{item.seller.rating}</Text>
            </View>
          </View>
        ) : null}
      </View>
    </ScrollView>
  );
}
