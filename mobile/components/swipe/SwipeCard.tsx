import { Ionicons } from '@expo/vector-icons';
import { Image } from 'expo-image';
import { LinearGradient } from 'expo-linear-gradient';
import { Text, View } from 'react-native';
import Animated, { Extrapolation, interpolate, useAnimatedStyle, type SharedValue } from 'react-native-reanimated';

import { CONDITION_LABELS, formatPrice } from '@/lib/format';
import { colors } from '@/lib/theme';
import type { Item } from '@/lib/types';

interface SwipeCardProps {
  item: Item;
  width: number;
  height: number;
  /** Photo affichée (la carte du dessus peut faire défiler ses photos). */
  photoIndex?: number;
  /** Déplacement de la carte : sert à afficher les tampons J'AIME / PASSER / SUPER. Absent = carte statique. */
  tx?: SharedValue<number>;
  ty?: SharedValue<number>;
}

/** Espace libre en bas de la carte pour les boutons d'action posés par-dessus (ils restent fixes pendant le swipe). */
export const CARD_BOTTOM_INSET = 104;
/** Zone du bouton « détails » (flèche), en points depuis le bas et le bord droit de la carte. */
export const INFO_BUTTON = { size: 44, right: 16, bottom: CARD_BOTTOM_INSET + 12 } as const;

/** Carte plein cadre : la photo occupe toute la carte, les infos se lisent sur un dégradé (comme Tinder). */
export function SwipeCard({ item, width, height, photoIndex = 0, tx, ty }: SwipeCardProps) {
  const photos = item.images;
  const uri = photos[Math.min(photoIndex, Math.max(0, photos.length - 1))]?.thumb_url;
  const details = [item.size ? `Taille ${item.size}` : null, CONDITION_LABELS[item.condition]].filter(Boolean).join(' · ');
  const location = [item.commune, item.city === item.commune ? null : item.city].filter(Boolean).join(', ');

  return (
    <View className="overflow-hidden rounded-3xl bg-navy" style={{ width, height }} accessibilityLabel={item.title}>
      <Image
        source={{ uri }}
        contentFit="cover"
        transition={120}
        recyclingKey={`${item.id}-${photoIndex}`}
        // Web : sans cela le navigateur lance un glisser-déposer natif de l'image, qui annule le geste de swipe
        draggable={false}
        style={{ position: 'absolute', top: 0, left: 0, right: 0, bottom: 0 }}
      />

      {/* Ombre légère en haut : les segments de photos restent lisibles sur une photo claire */}
      <LinearGradient pointerEvents="none" colors={['rgba(0,0,0,0.38)', 'rgba(0,0,0,0)']} style={{ position: 'absolute', top: 0, left: 0, right: 0, height: 96 }} />

      {photos.length > 1 ? (
        <View pointerEvents="none" className="absolute left-3 right-3 top-2.5 flex-row gap-1" accessibilityLabel={`Photo ${photoIndex + 1} sur ${photos.length}`}>
          {photos.map((photo, index) => (
            <View key={photo.public_id ?? index} className={`h-1 flex-1 rounded-full ${index === photoIndex ? 'bg-white' : 'bg-white/35'}`} />
          ))}
        </View>
      ) : null}

      {item.is_similar ? (
        <View pointerEvents="none" className="absolute right-3 top-7 rounded-full bg-black/55 px-3 py-1.5">
          <Text className="text-xs font-semibold text-white">Similaire</Text>
        </View>
      ) : null}

      <LinearGradient
        pointerEvents="none"
        colors={['rgba(0,0,0,0)', 'rgba(0,0,0,0.55)', 'rgba(0,0,0,0.88)']}
        locations={[0, 0.45, 1]}
        style={{ position: 'absolute', left: 0, right: 0, bottom: 0, height: CARD_BOTTOM_INSET + 190 }}
      />

      <View pointerEvents="none" className="absolute left-4 right-4 gap-1.5" style={{ bottom: CARD_BOTTOM_INSET + 8 }}>
        <View className="self-start rounded-full bg-brand px-3 py-1">
          <Text className="text-lg font-extrabold text-white">{formatPrice(item.price, item.currency)}</Text>
        </View>
        <Text className="pr-14 text-3xl font-extrabold text-white" numberOfLines={2}>
          {item.title}
        </Text>
        {details ? (
          <View className="flex-row items-center gap-2">
            <Ionicons name="pricetag-outline" size={16} color="#fff" />
            <Text className="text-base text-white/95">{details}</Text>
          </View>
        ) : null}
        <View className="flex-row items-center gap-4">
          {location ? (
            <View className="flex-row items-center gap-2">
              <Ionicons name="location-outline" size={16} color="#fff" />
              <Text className="text-base text-white/95">{location}</Text>
            </View>
          ) : null}
          {item.seller ? (
            <View className="flex-row items-center gap-1">
              <Ionicons name="star" size={14} color={colors.star} />
              <Text className="text-base text-white/95">{item.seller.rating}</Text>
            </View>
          ) : null}
        </View>
      </View>

      {/* Flèche « détails » : sa zone est reconnue par le geste de la carte (voir SwipeDeck) */}
      <View
        pointerEvents="none"
        className="absolute items-center justify-center rounded-full bg-black/45"
        style={{ width: INFO_BUTTON.size, height: INFO_BUTTON.size, right: INFO_BUTTON.right, bottom: INFO_BUTTON.bottom }}>
        <Ionicons name="chevron-up" size={26} color="#fff" />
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
