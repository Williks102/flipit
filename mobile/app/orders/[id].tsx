import { Ionicons } from '@expo/vector-icons';
import { useQueryClient } from '@tanstack/react-query';
import { Image } from 'expo-image';
import { router, Stack, useLocalSearchParams } from 'expo-router';
import { useState } from 'react';
import { ActivityIndicator, Pressable, ScrollView, Text, View } from 'react-native';

import { AmountRows } from '@/components/orders/AmountRows';
import { Avatar } from '@/components/ui/Avatar';
import { Badge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { ErrorState } from '@/components/ui/ErrorState';
import { LoadingView } from '@/components/ui/LoadingView';
import { TextField } from '@/components/ui/TextField';
import { useAuth } from '@/hooks/useAuth';
import { ORDERS_KEY, useOrder } from '@/hooks/useOrders';
import { useToast } from '@/hooks/useToast';
import { ORDER_STATUS, formatPrice } from '@/lib/format';
import { colors } from '@/lib/theme';
import type { Order } from '@/lib/types';
import { ApiError } from '@/services/api';
import { ordersService } from '@/services/orders';

const AWAITING_HANDOVER = ['paid_in_escrow', 'shipped', 'delivered'];

export default function OrderScreen() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const { data: order, isLoading, isError, error, refetch } = useOrder(id);

  if (isLoading) return <LoadingView />;
  if (isError || !order) {
    return (
      <View className="flex-1 bg-white">
        <Stack.Screen options={{ title: 'Commande' }} />
        <ErrorState message={error?.message ?? 'Commande introuvable.'} onRetry={() => void refetch()} />
      </View>
    );
  }

  const status = ORDER_STATUS[order.status] ?? { label: order.status, tone: 'neutral' as const };
  const isBuyer = order.role === 'buyer';

  return (
    <ScrollView className="flex-1 bg-white" contentContainerClassName="gap-5 p-4 pb-10">
      <Stack.Screen options={{ title: 'Commande' }} />

      <StatusHeader order={order} />

      <Pressable
        accessibilityRole="button"
        accessibilityLabel={`Voir l’article ${order.item.title}`}
        onPress={() => router.push({ pathname: '/item/[id]', params: { id: order.item.id } })}
        className="flex-row items-center gap-3 rounded-2xl border border-line p-3 active:bg-surface">
        {order.item.thumb_url ? <Image source={{ uri: order.item.thumb_url }} contentFit="cover" style={{ width: 56, height: 70, borderRadius: 10 }} /> : null}
        <View className="flex-1 gap-1">
          <Text className="text-base font-semibold text-ink" numberOfLines={2}>
            {order.item.title}
          </Text>
          <Badge text={status.label} tone={status.tone} />
        </View>
        <Ionicons name="chevron-forward" size={18} color={colors.muted} />
      </Pressable>

      {order.counterpart ? (
        <View className="flex-row items-center gap-3">
          <Avatar name={order.counterpart.full_name} uri={order.counterpart.avatar_url} size={44} />
          <View>
            <Text className="text-xs text-muted">{isBuyer ? 'Vendeur' : 'Acheteur'}</Text>
            <Text className="text-base font-semibold text-ink">{order.counterpart.full_name}</Text>
          </View>
        </View>
      ) : null}

      {isBuyer ? <BuyerPin order={order} /> : null}
      {!isBuyer && AWAITING_HANDOVER.includes(order.status) ? <SellerConfirm order={order} /> : null}
      {isBuyer && order.status === 'pending_payment' ? <PendingPayment order={order} /> : null}

      {isBuyer ? (
        <AmountRows
          currency={order.currency}
          rows={[
            { label: 'Article', value: order.item_price },
            { label: 'Protection acheteur', value: order.buyer_protection_fee },
            ...(Number(order.delivery_fee) > 0 ? [{ label: 'Livraison', value: order.delivery_fee }] : []),
            { label: order.status === 'pending_payment' ? 'Total à payer' : 'Total payé', value: order.total_paid, strong: true },
          ]}
        />
      ) : (
        <AmountRows currency={order.currency} rows={[{ label: 'Vous recevrez', value: order.item_price, strong: true }]} />
      )}

      {isBuyer && order.paystack_reference ? <Text className="text-center text-xs text-muted">Référence de paiement : {order.paystack_reference}</Text> : null}
    </ScrollView>
  );
}

/** Bandeau de situation : ce qui se passe, et ce que l'utilisateur doit faire. */
function StatusHeader({ order }: { order: Order }) {
  const isBuyer = order.role === 'buyer';
  const content = (() => {
    switch (order.status) {
      case 'pending_payment':
        return { icon: 'time-outline', color: colors.warning, title: 'Paiement en attente', text: 'Dès que votre paiement est confirmé par Paystack, vous recevez votre code PIN.' } as const;
      case 'paid_in_escrow':
      case 'shipped':
      case 'delivered':
        return isBuyer
          ? ({ icon: 'lock-closed', color: colors.brand, title: 'Paiement reçu', text: 'Votre argent est bloqué en sécurité. Retrouvez le vendeur et donnez-lui votre code PIN à la remise de l’article.' } as const)
          : ({ icon: 'cash-outline', color: colors.brand, title: 'Article payé : à remettre', text: 'L’acheteur a payé. Remettez-lui l’article, puis saisissez le code PIN qu’il vous donne pour recevoir votre argent.' } as const);
      case 'completed':
        return isBuyer
          ? ({ icon: 'checkmark-circle', color: colors.success, title: 'Commande terminée', text: 'Vous avez reçu votre article. Merci pour votre achat !' } as const)
          : ({ icon: 'checkmark-circle', color: colors.success, title: 'Vente terminée', text: `Vous avez été crédité de ${formatPrice(order.item_price, order.currency)} dans votre portefeuille.` } as const);
      case 'refunded':
        return { icon: 'return-up-back', color: colors.muted, title: 'Commande remboursée', text: 'Cette commande a été remboursée. Le remboursement peut prendre quelques jours selon votre moyen de paiement.' } as const;
      default:
        return { icon: 'alert-circle', color: colors.warning, title: 'Commande en litige', text: 'Notre équipe examine cette commande.' } as const;
    }
  })();

  return (
    <View className="items-center gap-2 rounded-2xl bg-surface p-5">
      <Ionicons name={content.icon} size={44} color={content.color} />
      <Text className="text-center text-xl font-bold text-navy">{content.title}</Text>
      <Text className="text-center text-base leading-6 text-muted">{content.text}</Text>
    </View>
  );
}

/** Code PIN de l'acheteur : à ne donner qu'au moment de la remise, en main propre. */
function BuyerPin({ order }: { order: Order }) {
  if (!order.delivery_pin || order.status === 'pending_payment') return null;

  return (
    <View className="items-center gap-3 rounded-2xl border-2 border-brand bg-brand-soft p-5" accessibilityLabel={`Votre code PIN de remise : ${order.delivery_pin.split('').join(' ')}`}>
      <Text className="text-sm font-semibold uppercase text-brand">Votre code PIN de remise</Text>
      <View className="flex-row gap-3">
        {order.delivery_pin.split('').map((digit, index) => (
          <View key={index} className="h-16 w-14 items-center justify-center rounded-xl bg-white">
            <Text className="text-4xl font-extrabold text-navy">{digit}</Text>
          </View>
        ))}
      </View>
      <View className="flex-row items-start gap-2">
        <Ionicons name="warning-outline" size={18} color={colors.brand} />
        <Text className="flex-1 text-sm leading-5 text-ink">
          Ne donnez ce code qu’<Text className="font-bold">après avoir vérifié l’article</Text>, en main propre. Dès que le vendeur le saisit, il est payé et la vente est définitive.
        </Text>
      </View>
    </View>
  );
}

/** Paiement non confirmé : on attend le webhook ; si l'acheteur a abandonné, il peut recommencer. */
function PendingPayment({ order }: { order: Order }) {
  return (
    <View className="gap-3 rounded-2xl border border-line p-4">
      <View className="flex-row items-center gap-3">
        <ActivityIndicator color={colors.brand} />
        <Text className="flex-1 text-sm text-ink">Vérification du paiement en cours…</Text>
      </View>
      <Text className="text-xs text-muted">Si vous avez quitté la page de paiement sans payer, vous pouvez recommencer.</Text>
      <Button
        title="Recommencer le paiement"
        variant="secondary"
        size="sm"
        onPress={() => router.replace({ pathname: '/checkout/[itemId]', params: { itemId: order.item.id } })}
      />
    </View>
  );
}

/** Le vendeur saisit le code PIN donné par l'acheteur pour confirmer la remise et recevoir son argent. */
function SellerConfirm({ order }: { order: Order }) {
  const queryClient = useQueryClient();
  const toast = useToast();
  const { refreshUser } = useAuth();
  const [pin, setPin] = useState('');
  const [error, setError] = useState<string | null>(null);
  const [loading, setLoading] = useState(false);

  async function confirm() {
    setLoading(true);
    setError(null);
    try {
      const updated = await ordersService.confirmDelivery(order.id, pin);
      queryClient.setQueryData([...ORDERS_KEY, 'detail', order.id], updated);
      void queryClient.invalidateQueries({ queryKey: ORDERS_KEY });
      void queryClient.invalidateQueries({ queryKey: ['my-items'] });
      void refreshUser(); // le solde du portefeuille vient de changer
      toast.show({ message: 'Vente confirmée : votre portefeuille est crédité', icon: 'checkmark-circle', iconColor: '#22c55e' });
    } catch (e) {
      if (e instanceof ApiError && e.status === 422 && typeof e.data?.remaining_attempts === 'number') {
        const left = e.data.remaining_attempts;
        setError(left > 0 ? `Code PIN incorrect. Il vous reste ${left} ${left > 1 ? 'essais' : 'essai'}.` : 'Code PIN incorrect. Plus aucun essai : réessayez plus tard.');
      } else {
        setError(e instanceof ApiError ? e.message : 'Confirmation impossible. Réessayez.');
      }
      setPin('');
    } finally {
      setLoading(false);
    }
  }

  return (
    <View className="gap-3 rounded-2xl border border-line p-4">
      <Text className="text-base font-bold text-navy">Confirmer la remise</Text>
      <TextField
        label="Code PIN donné par l’acheteur"
        value={pin}
        onChangeText={(text) => {
          setPin(text.replace(/[^0-9]/g, '').slice(0, 4));
          setError(null);
        }}
        keyboardType="number-pad"
        maxLength={4}
        placeholder="4 chiffres"
        error={error ?? undefined}
      />
      <Button title="Confirmer et recevoir mon paiement" icon="checkmark-circle-outline" onPress={confirm} loading={loading} disabled={pin.length !== 4} />
      <Text className="text-xs text-muted">Demandez le code seulement quand l’acheteur a l’article en main. Après 5 essais erronés, la saisie est bloquée.</Text>
    </View>
  );
}
