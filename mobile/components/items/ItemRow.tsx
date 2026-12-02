import { Image } from 'expo-image';
import { Pressable, Text, View } from 'react-native';

import { Badge } from '@/components/ui/Badge';
import { formatPrice } from '@/lib/format';
import type { Item, ItemStatus } from '@/lib/types';

const STATUS: Record<ItemStatus, { label: string; tone: 'success' | 'warning' | 'neutral' }> = {
  available: { label: 'Disponible', tone: 'success' },
  reserved: { label: 'Réservé', tone: 'warning' },
  sold: { label: 'Vendu', tone: 'neutral' },
};

/** Ligne de liste : vignette, titre, prix et statut (Mes articles). */
export function ItemRow({ item, onPress }: { item: Item; onPress: () => void }) {
  const status = STATUS[item.status];

  return (
    <Pressable
      accessibilityRole="button"
      onPress={onPress}
      className="flex-row items-center gap-3 rounded-2xl border border-line bg-white p-3 active:bg-surface">
      <Image source={{ uri: item.images[0]?.thumb_url }} contentFit="cover" style={{ width: 64, height: 80, borderRadius: 12 }} />
      <View className="flex-1 gap-1">
        <Text className="text-base font-semibold text-ink" numberOfLines={2}>
          {item.title}
        </Text>
        <Text className="text-base font-extrabold text-brand">{formatPrice(item.price, item.currency)}</Text>
        <Badge text={status.label} tone={status.tone} />
      </View>
    </Pressable>
  );
}
