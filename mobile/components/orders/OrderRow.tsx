import { Image } from 'expo-image';
import { Pressable, Text, View } from 'react-native';

import { Badge } from '@/components/ui/Badge';
import { ORDER_STATUS, formatPrice } from '@/lib/format';
import type { Order } from '@/lib/types';

export function OrderRow({ order, onPress }: { order: Order; onPress: () => void }) {
  const status = ORDER_STATUS[order.status] ?? { label: order.status, tone: 'neutral' as const };
  const isSeller = order.role === 'seller';
  // L'acheteur voit ce qu'il a payé ; le vendeur voit ce qu'il recevra (sans les frais de l'acheteur)
  const amount = isSeller ? order.item_price : order.total_paid;
  const toHandOver = isSeller && order.status === 'paid_in_escrow';

  return (
    <Pressable
      accessibilityRole="button"
      accessibilityLabel={`Commande ${order.item.title}, ${status.label}`}
      onPress={onPress}
      className={`flex-row items-center gap-3 rounded-2xl border bg-white p-3 active:bg-surface ${toHandOver ? 'border-brand' : 'border-line'}`}>
      {order.item.thumb_url ? <Image source={{ uri: order.item.thumb_url }} contentFit="cover" style={{ width: 56, height: 70, borderRadius: 10 }} /> : null}
      <View className="flex-1 gap-1">
        <Text className="text-base font-semibold text-ink" numberOfLines={1}>
          {order.item.title}
        </Text>
        <Text className="text-sm text-muted" numberOfLines={1}>
          {isSeller ? 'Acheteur' : 'Vendeur'} : {order.counterpart?.full_name ?? '—'}
        </Text>
        <View className="flex-row items-center gap-2">
          <Text className="text-base font-extrabold text-brand">{formatPrice(amount, order.currency)}</Text>
          <Badge text={toHandOver ? 'À remettre' : status.label} tone={toHandOver ? 'brand' : status.tone} />
        </View>
      </View>
    </Pressable>
  );
}
