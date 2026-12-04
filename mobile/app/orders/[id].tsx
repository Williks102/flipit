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
import { ReasonSheet } from '@/components/ui/ReasonSheet';
import { ReviewSheet } from '@/components/ui/ReviewSheet';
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
const PIN_VISIBLE = ['paid_in_escrow', 'shipped', 'delivered'];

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
      {!isBuyer && AWAITING_HANDOVER.includes(order.status) && !order.cancellation_requested_at ? <SellerConfirm order={order} /> : null}
      {order.cancellation_requested_at && AWAITING_HANDOVER.includes(order.status) ? <CancellationNotice order={order} /> : null}
      {isBuyer && order.status === 'pending_payment' ? <PendingPayment order={order} /> : null}
      {order.status === 'disputed' ? <DisputeNotice order={order} /> : null}
      {AWAITING_HANDOVER.includes(order.status) ? <ProblemActions order={order} /> : null}

      {order.status === 'completed' && order.counterpart ? <ReviewCard order={order} /> : null}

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
        return { icon: 'time-outline', color: colors.warning, title: 'Paiement en attente', text: order.payment_provider === 'feexpay' ? 'Validez la demande de paiement reçue sur votre téléphone. Dès qu’elle est confirmée, vous recevez votre code PIN.' : 'Dès que votre paiement est confirmé par Paystack, vous recevez votre code PIN.' } as const;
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
        return isBuyer
          ? ({ icon: 'return-up-back', color: colors.muted, title: 'Commande remboursée', text: 'Vous avez été remboursé. Le remboursement peut prendre quelques jours selon votre moyen de paiement.' } as const)
          : ({ icon: 'return-up-back', color: colors.muted, title: 'Commande remboursée', text: 'L’acheteur a été remboursé et votre article est de nouveau en vente.' } as const);
      case 'cancelled':
        return { icon: 'close-circle-outline', color: colors.muted, title: 'Commande annulée', text: 'Cette commande n’a pas abouti.' } as const;
      default:
        return { icon: 'alert-circle', color: colors.warning, title: 'Commande en litige', text: 'Notre équipe examine cette commande. La remise est suspendue : le code PIN ne peut plus être saisi tant que le litige n’est pas réglé.' } as const;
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
  if (!order.delivery_pin || !PIN_VISIBLE.includes(order.status) || order.cancellation_requested_at) return null;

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
        <Text className="flex-1 text-sm text-ink">
          {order.payment_provider === 'feexpay' ? 'En attente de votre validation sur le téléphone…' : 'Vérification du paiement en cours…'}
        </Text>
      </View>
      <Text className="text-xs text-muted">
        {order.payment_provider === 'feexpay'
          ? 'Pas de demande reçue ou délai dépassé ? Vous pouvez recommencer.'
          : 'Si vous avez quitté la page de paiement sans payer, vous pouvez recommencer.'}
      </Text>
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

/** Annulation demandée par le vendeur : la remise est suspendue jusqu'à la décision de l'équipe. */
function CancellationNotice({ order }: { order: Order }) {
  return (
    <View className="gap-1 rounded-2xl border border-amber-300 bg-amber-50 p-4" accessibilityRole="alert">
      <Text className="text-sm font-bold text-amber-800">Annulation demandée par le vendeur</Text>
      {order.cancellation_reason ? <Text className="text-base leading-6 text-ink">{order.cancellation_reason}</Text> : null}
      <Text className="text-sm leading-5 text-muted">
        Notre équipe examine la demande ; la remise est suspendue d’ici là.
        {order.role === 'buyer' ? ' Si vous n’êtes pas d’accord, signalez un problème ci-dessous.' : ''}
      </Text>
    </View>
  );
}

/** Litige ouvert : rappelle le motif signalé. */
function DisputeNotice({ order }: { order: Order }) {
  if (!order.dispute_reason) return null;

  return (
    <View className="gap-1 rounded-2xl border border-amber-300 bg-amber-50 p-4" accessibilityRole="alert">
      <Text className="text-sm font-bold text-amber-800">Motif du litige</Text>
      <Text className="text-base leading-6 text-ink">{order.dispute_reason}</Text>
    </View>
  );
}

/**
 * Sortie du séquestre : ce qu'on peut faire quand la vente ne se passe pas comme prévu.
 * - le vendeur peut demander l'annulation (seule l'équipe rembourse ou refuse) ;
 * - l'un ou l'autre peut signaler un problème (la remise est suspendue, l'équipe tranche).
 */
function ProblemActions({ order }: { order: Order }) {
  const queryClient = useQueryClient();
  const toast = useToast();
  const [cancelOpen, setCancelOpen] = useState(false);
  const [disputeOpen, setDisputeOpen] = useState(false);
  const isSeller = order.role === 'seller';

  async function refreshAfter(updated: Order) {
    queryClient.setQueryData([...ORDERS_KEY, 'detail', order.id], updated);
    void queryClient.invalidateQueries({ queryKey: ORDERS_KEY });
    void queryClient.invalidateQueries({ queryKey: ['my-items'] });
  }

  return (
    <View className="gap-2 rounded-2xl border border-line p-4">
      <Text className="text-base font-bold text-navy">Un problème ?</Text>
      <View className="gap-2">
        {isSeller && !order.cancellation_requested_at ? <Button title="Demander l’annulation" variant="secondary" size="sm" icon="close-circle-outline" onPress={() => setCancelOpen(true)} /> : null}
        <Button title="Signaler un problème" variant="ghost" size="sm" icon="flag-outline" onPress={() => setDisputeOpen(true)} />
      </View>

      <ReasonSheet
        visible={cancelOpen}
        title="Demander l’annulation ?"
        message="La remise sera suspendue et notre équipe examinera votre demande. Seule l’équipe peut rembourser l’acheteur."
        confirmLabel="Envoyer la demande"
        reasonLabel="Pourquoi annuler ?"
        minLength={5}
        onClose={() => setCancelOpen(false)}
        onSubmit={async (reason) => {
          await refreshAfter(await ordersService.cancel(order.id, reason));
          setCancelOpen(false);
          toast.show({ message: 'Demande envoyée : notre équipe va l’examiner', icon: 'checkmark-circle', iconColor: '#22c55e' });
        }}
      />

      <ReasonSheet
        visible={disputeOpen}
        title="Signaler un problème"
        message="La remise sera suspendue et notre équipe examinera la commande. Décrivez ce qui s’est passé."
        confirmLabel="Ouvrir un litige"
        reasonLabel="Que s’est-il passé ?"
        minLength={10}
        onClose={() => setDisputeOpen(false)}
        onSubmit={async (reason) => {
          await refreshAfter(await ordersService.dispute(order.id, reason));
          setDisputeOpen(false);
          toast.show({ message: 'Litige ouvert : notre équipe examine la commande', icon: 'flag', iconColor: '#fbbf24' });
        }}
      />
    </View>
  );
}

/** Après une vente terminée : noter l'autre partie (une seule fois), ou revoir son avis. */
function ReviewCard({ order }: { order: Order }) {
  const queryClient = useQueryClient();
  const toast = useToast();
  const [open, setOpen] = useState(false);
  const name = order.counterpart?.full_name ?? (order.role === 'buyer' ? 'le vendeur' : 'l’acheteur');

  if (order.my_review) {
    return (
      <View className="flex-row items-center gap-2 rounded-2xl bg-surface p-4">
        <Ionicons name="star" size={18} color={colors.star} />
        <Text className="flex-1 text-sm text-ink">Votre avis : {order.my_review.rating}/5{order.my_review.comment ? ` · « ${order.my_review.comment} »` : ''}</Text>
      </View>
    );
  }

  return (
    <View className="gap-2 rounded-2xl border border-line p-4">
      <Text className="text-base font-bold text-navy">Comment s’est passée la vente ?</Text>
      <Button title={`Noter ${name}`} icon="star-outline" variant="secondary" size="sm" onPress={() => setOpen(true)} />
      <ReviewSheet
        visible={open}
        orderId={order.id}
        name={name}
        onClose={() => setOpen(false)}
        onDone={(review) => {
          setOpen(false);
          queryClient.setQueryData([...ORDERS_KEY, 'detail', order.id], { ...order, my_review: review });
          toast.show({ message: 'Merci pour votre avis', icon: 'checkmark-circle', iconColor: '#22c55e' });
        }}
      />
    </View>
  );
}
