import { Image } from 'expo-image';
import { Pressable, Text, View } from 'react-native';

import type { FeaturedCollection } from '@/lib/types';

export function CollectionBanner({ collection, onPress }: { collection: FeaturedCollection; onPress: () => void }) {
  return (
    <Pressable
      accessibilityRole="button"
      onPress={onPress}
      className="active:opacity-80">
    <View
      className="h-40 w-72 overflow-hidden rounded-2xl"
      style={{ backgroundColor: collection.theme_color }}
      accessibilityLabel={collection.title}>
      <Image source={{ uri: collection.banner_image_url }} contentFit="cover" style={{ position: 'absolute', inset: 0 }} />
      <View className="flex-1 justify-end bg-black/30 p-4">
        <Text className="text-lg font-bold text-white" numberOfLines={2}>
          {collection.title}
        </Text>
        {collection.subtitle ? (
          <Text className="text-sm text-white/90" numberOfLines={1}>
            {collection.subtitle}
          </Text>
        ) : null}
      </View>
    </View>
    </Pressable>
  );
}
