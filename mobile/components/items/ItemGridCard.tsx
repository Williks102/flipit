import { Image } from 'expo-image';
import { Pressable, Text, View } from 'react-native';

import { CONDITION_LABELS, formatPrice } from '@/lib/format';
import type { Item } from '@/lib/types';

/** Carte article des grilles (favoris) : photo 4:5, prix en évidence, titre et état. */
export function ItemGridCard({ item, onPress }: { item: Item; onPress: () => void }) {
  return (
    <Pressable
      accessibilityRole="button"
      accessibilityLabel={`${item.title}, ${formatPrice(item.price, item.currency)}`}
      onPress={onPress}
      className="w-[48%] gap-2 active:opacity-80">
      <View className="aspect-[4/5] overflow-hidden rounded-2xl bg-surface">
        <Image
          source={{ uri: item.images[0]?.thumb_url }}
          contentFit="cover"
          transition={120}
          style={{ position: 'absolute', top: 0, left: 0, right: 0, bottom: 0 }}
        />
        <View className="absolute left-2 top-2 rounded-full bg-brand px-2.5 py-1">
          <Text className="text-sm font-extrabold text-white">{formatPrice(item.price, item.currency)}</Text>
        </View>
      </View>
      <View className="gap-0.5 px-0.5">
        <Text className="text-base font-semibold text-ink" numberOfLines={1}>
          {item.title}
        </Text>
        <Text className="text-xs text-muted" numberOfLines={1}>
          {[item.size ? `Taille ${item.size}` : null, CONDITION_LABELS[item.condition]].filter(Boolean).join(' · ')}
        </Text>
      </View>
    </Pressable>
  );
}
