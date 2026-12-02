import { Ionicons } from '@expo/vector-icons';
import { Image } from 'expo-image';
import { Text, View } from 'react-native';
import Animated, { Extrapolation, interpolate, useAnimatedStyle, type SharedValue } from 'react-native-reanimated';

import { CONDITION_LABELS, formatPrice } from '@/lib/format';
import { colors } from '@/lib/theme';
import type { Item } from '@/lib/types';

interface SwipeCardProps {
  item: Item;
  width: number;
  height: number;
  /** Déplacement de la carte : sert à afficher les tampons J'AIME / PASSER / SUPER. Absent = carte statique. */
  tx?: SharedValue<number>;
  ty?: SharedValue<number>;
}

export function SwipeCard({ item, width, height, tx, ty }: SwipeCardProps) {
  const details = [item.size ? `Taille ${item.size}` : null, CONDITION_LABELS[item.condition]].filter(Boolean).join(' · ');
  const location = [item.commune, item.city === item.commune ? null : item.city].filter(Boolean).join(', ');

  return (
    <View className="overflow-hidden rounded-3xl bg-surface" style={{ width, height }} accessibilityLabel={item.title}>
      <Image
        source={{ uri: item.images[0]?.thumb_url }}
        contentFit="cover"
        transition={120}
        recyclingKey={item.id}
        // Web : sans cela le navigateur lance un glisser-déposer natif de l'image, qui annule le geste de swipe
        draggable={false}
        style={{ position: 'absolute', top: 0, left: 0, right: 0, bottom: 0 }}
      />

      <View className="absolute left-3 top-3 rounded-full bg-brand px-3 py-1.5">
        <Text className="text-base font-extrabold text-white">{formatPrice(item.price, item.currency)}</Text>
      </View>

      {item.is_similar ? (
        <View className="absolute right-3 top-3 rounded-full bg-black/55 px-3 py-1.5">
          <Text className="text-xs font-semibold text-white">Similaire</Text>
        </View>
      ) : null}

      <View className="absolute bottom-0 left-0 right-0 gap-1 bg-black/45 p-4">
        <Text className="text-xl font-bold text-white" numberOfLines={2}>
          {item.title}
        </Text>
        {details ? <Text className="text-sm text-white/90">{details}</Text> : null}
        <View className="flex-row items-center gap-3">
          {location ? <Text className="text-sm text-white/90">{location}</Text> : null}
          {item.seller ? (
            <View className="flex-row items-center gap-1">
              <Ionicons name="star" size={13} color={colors.star} />
              <Text className="text-sm text-white/90">{item.seller.rating}</Text>
            </View>
          ) : null}
        </View>
      </View>

      {tx && ty ? <Stamps tx={tx} ty={ty} width={width} /> : null}
    </View>
  );
}

function Stamps({ tx, ty, width }: { tx: SharedValue<number>; ty: SharedValue<number>; width: number }) {
  const reach = width * 0.25;

  const like = useAnimatedStyle(() => ({
    opacity: interpolate(tx.value, [0, reach], [0, 1], Extrapolation.CLAMP),
  }));
  const pass = useAnimatedStyle(() => ({
    opacity: interpolate(tx.value, [-reach, 0], [1, 0], Extrapolation.CLAMP),
  }));
  const superLike = useAnimatedStyle(() => ({
    // le tampon « SUPER » n'apparaît que si le geste est surtout vertical
    opacity:
      interpolate(ty.value, [-reach, 0], [1, 0], Extrapolation.CLAMP) *
      (Math.abs(ty.value) > Math.abs(tx.value) ? 1 : 0),
  }));

  return (
    <>
      <Animated.View pointerEvents="none" style={[{ position: 'absolute', top: 48, left: 20, transform: [{ rotate: '-14deg' }] }, like]}>
        <Text className="rounded-lg border-4 border-green-500 px-3 py-1 text-3xl font-extrabold text-green-500">J’AIME</Text>
      </Animated.View>
      <Animated.View pointerEvents="none" style={[{ position: 'absolute', top: 48, right: 20, transform: [{ rotate: '14deg' }] }, pass]}>
        <Text className="rounded-lg border-4 border-red-500 px-3 py-1 text-3xl font-extrabold text-red-500">PASSER</Text>
      </Animated.View>
      <Animated.View pointerEvents="none" style={[{ position: 'absolute', alignSelf: 'center', top: '40%' }, superLike]}>
        <Text className="rounded-lg border-4 border-sky-500 px-3 py-1 text-3xl font-extrabold text-sky-500">SUPER ★</Text>
      </Animated.View>
    </>
  );
}
