import { Image } from 'expo-image';
import { Pressable, Text, View } from 'react-native';

import type { Category } from '@/lib/types';

export function CategoryGrid({ categories, onPress }: { categories: Category[]; onPress: (category: Category) => void }) {
  return (
    <View className="flex-row flex-wrap gap-3">
      {categories.map((category) => (
        <Pressable
          key={category.id}
          accessibilityRole="button"
          onPress={() => onPress(category)}
          className="h-28 w-[48%] overflow-hidden rounded-2xl bg-brand/10 active:opacity-80"
          accessibilityLabel={`${category.name}, ${category.available_count} articles`}>
          {category.cover_image_url ? (
            <Image source={{ uri: category.cover_image_url }} contentFit="cover" style={{ position: 'absolute', inset: 0 }} />
          ) : null}
          <View className={`flex-1 justify-end p-3 ${category.cover_image_url ? 'bg-black/30' : ''}`}>
            <Text className={`text-base font-bold ${category.cover_image_url ? 'text-white' : 'text-ink'}`} numberOfLines={1}>
              {category.name}
            </Text>
            <Text className={`text-xs ${category.cover_image_url ? 'text-white/90' : 'text-muted'}`}>
              {category.available_count} {category.available_count > 1 ? 'articles' : 'article'}
            </Text>
          </View>
        </Pressable>
      ))}
    </View>
  );
}
