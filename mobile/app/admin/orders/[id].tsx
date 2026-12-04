import { useQueryClient } from '@tanstack/react-query';
import { Image } from 'expo-image';
import { Stack, useLocalSearchParams } from 'expo-router';
import { useState } from 'react';
import { ScrollView, Text, View } from 'react-native';

import { Badge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { ErrorState } from '@/components/ui/ErrorState';
import { LoadingView } from '@/components/ui/LoadingView';
import { ReasonSheet } from '@/components/ui/ReasonSheet';
import { ADMIN_KEY, useAdminOrder } from '@/hooks/useAdmin';
import { useToast } from '@/hooks/useToast';
import { ORDER_STATUS, PAYMENT_ISSUE, formatDateTime, formatPrice } from '@/lib/format';
import type { AdminOrder, AdminParty } from '@/lib/types';
import { ApiError } from '@/services/api';
import { adminService } from '@/services/admin';

const SETTLEABLE = ['paid_in_escrow', 'shipped', 'delivered', 'disputed'];

export default function AdminOrderScreen() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const { data: order, isLoading, isError, error, refetch } = useAdminOrder(id);
  const queryClient = useQueryClient();
  const toast = useToast();
  const [sheet, setSheet] = useState<'refund' | 'release' | 'decline' | null>(null);
  const [unlocking, setUnlocking] = useState(false);

  if (isLoading) return <LoadingView />;
  if (isError || !order) return <ErrorState message={error?.message ?? 'Commande introuvable.'} onRetry={() => void refetch()} />;

  const status = ORDER_STATUS[order.status] ?? { label: order.status, tone: 'neutral' as const };
  const settleable = SETTLEABLE.includes(order.status);

  const applied = (updated: AdminOrder, message: string) => {
    queryClient.setQueryData([...ADMIN_KEY, 'order', order.id], updated);
    void queryClient.invalidateQueries({ queryKey: ADMIN_KEY });
    setSheet(null);
    toast.show({ message, icon: 'checkmark-circle', iconColor: '#22c55e' });
  };

  return (
    <ScrollView className="flex-1 bg-white" contentContainerClassName="gap-4 p-4 pb-10">
      <Stack.Screen options={{ title: 'Commande' }} />

      <View className="flex-row items-center gap-3 rounded-2xl border border-line p-3">
        {order.item.thumb_url ? <Image source={{ uri: order.item.thumb_url }} contentFit="cover" style={{ width: 56, height: 70, borderRadius: 10 }} /> : null}
        <View className="flex-1 gap-1.5">
          <Text className="text-base font-semibold text-ink" numberOfLines={2}>
            {order.item.title}
          </Text>
          <View className="flex-row flex-wrap gap-2">
            <Badge text={status.label} tone={status.tone} />
            {order.is_stuck ? <Badge text="Bloquée" tone="warning" /> : null}
          </View>
        </View>
      </View>

      {order.dispute_reason ? (
        <View className="gap-1 rounded-2xl border border-amber-300 bg-amber-50 p-4" accessibilityRole="alert">
          <Text className="text-sm font-bold text-amber-800">Litige{order.disputed_at ? ` · ${formatDateTime(order.disputed_at)}` : ''}</Text>
          <Text className="text-base leading-6 text-ink">{order.dispute_reason}</Text>
        </View>
      ) : null}

      {order.cancellation_requested_at && settleable && order.status !== 'disputed' ? (
        <View className="gap-1 rounded-2xl border border-amber-300 bg-amber-50 p-4" accessibilityRole="alert">
          <Text className="text-sm font-bold text-amber-800">Annulation demandée par le vendeur · {formatDateTime(order.cancellation_requested_at)}</Text>
          <Text className="text-base leading-6 text-ink">{order.cancellation_reason}</Text>
        </View>
      ) : null}

      {order.resolution_note && PAYMENT_ISSUE[order.resolution_note] ? (
        <View className="gap-1 rounded-2xl border border-amber-300 bg-amber-50 p-4" accessibilityRole="alert">
          <Text className="text-sm font-bold text-amber-800">Incident de paiement</Text>
          <Text className="text-base leading-6 text-ink">{PAYMENT_ISSUE[order.resolution_note]}</Text>
        </View>
      ) : null}

      {order.refunded_amount && Number(order.refunded_amount) < Number(order.total_paid) ? (
        <View className="rounded-2xl bg-surface p-4">
          <Text className="text-sm text-ink">Remboursé : {formatPrice(order.refunded_amount, order.currency)} sur {formatPrice(order.total_paid, order.currency)} payés.</Text>
        </View>
      ) : null}

      {order.refund_status === 'failed' ? (
        <View className="gap-1 rounded-2xl border border-red-300 bg-red-50 p-4" accessibilityRole="alert">
          <Text className="text-sm font-bold text-red-800">Remboursement échoué</Text>
          <Text className="text-base leading-6 text-ink">Le transfert FeexPay vers l’acheteur n’a pas abouti : envoyez {formatPrice(order.total_paid, order.currency)} à {order.buyer?.full_name ?? 'l’acheteur'} par Mobile Money ({order.buyer?.phone ?? 'numéro inconnu'}).</Text>
        </View>
      ) : null}

      <Party title="Acheteur" party={order.buyer} />
      <Party title="Vendeur" party={order.seller} />

      <View className="gap-2 rounded-2xl bg-surface p-4">
        <Line label="Prix de l’article" value={formatPrice(order.item_price, order.currency)} />
        <Line label="Frais de protection" value={formatPrice(order.buyer_protection_fee, order.currency)} />
        <Line label="Total payé" value={formatPrice(order.total_paid, order.currency)} strong />
        <Line label="Créée le" value={formatDateTime(order.created_at)} />
        {order.completed_at ? <Line label="Terminée le" value={formatDateTime(order.completed_at)} /> : null}
        {order.paystack_reference ? <Line label="Référence" value={order.paystack_reference} /> : null}
      </View>

      {order.resolution_note ? (
        <View className="gap-1 rounded-2xl border border-line p-4">
          <Text className="text-sm font-bold text-navy">Décision enregistrée</Text>
          <Text className="text-base text-ink">{order.resolution_note}</Text>
        </View>
      ) : null}

      {settleable ? (
        <View className="gap-3 rounded-2xl border border-line p-4">
          <Text className="text-base font-bold text-navy">Trancher</Text>
          <Text className="text-sm leading-5 text-muted">
            L’argent est en séquestre. Choisissez qui doit le recevoir : la décision est définitive et enregistrée dans le journal.
          </Text>
          <Button title="Rembourser l’acheteur" variant="danger" icon="return-up-back" onPress={() => setSheet('refund')} />
          {order.cancellation_requested_at && order.status !== 'disputed' ? (
            <Button title="Refuser l’annulation" variant="secondary" icon="close-circle-outline" onPress={() => setSheet('decline')} />
          ) : null}
          <Button title="Valider la vente et payer le vendeur" icon="checkmark-circle-outline" onPress={() => setSheet('release')} />
        </View>
      ) : null}

      {order.pin_locked ? (
        <Button
          title="Débloquer la saisie du PIN"
          variant="secondary"
          icon="lock-open-outline"
          loading={unlocking}
          onPress={async () => {
            setUnlocking(true);
            try {
              applied(await adminService.unlockPin(order.id), 'Saisie du PIN débloquée');
            } catch (e) {
              toast.show({ message: e instanceof ApiError ? e.message : 'Action impossible.', icon: 'alert-circle', iconColor: '#f87171' });
            } finally {
              setUnlocking(false);
            }
          }}
        />
      ) : null}

      <ReasonSheet
        visible={sheet === 'refund'}
        title="Rembourser l’acheteur ?"
        message={`Jusqu’à ${formatPrice(order.total_paid, order.currency)} seront remboursés à ${order.buyer?.full_name ?? 'l’acheteur'} et l’article sera de nouveau en vente. Le vendeur ne sera pas payé. Pour un transfert Mobile Money, vous pouvez déduire les frais du réseau.`}
        confirmLabel="Rembourser"
        destructive
        reasonLabel="Raison de la décision"
        amountField={{ label: 'Montant à rembourser (FCFA)', initial: Math.round(Number(order.total_paid)), max: Math.round(Number(order.total_paid)) }}
        onClose={() => setSheet(null)}
        onSubmit={async (note, amount) => {
          const full = Math.round(Number(order.total_paid));
          applied(await adminService.refundOrder(order.id, note, amount !== undefined && amount < full ? amount : undefined), 'Acheteur remboursé');
        }}
      />
      <ReasonSheet
        visible={sheet === 'decline'}
        title="Refuser l’annulation ?"
        message="La vente continue : la remise est de nouveau possible. Le vendeur et l’acheteur en seront informés avec votre motif."
        confirmLabel="Refuser"
        reasonLabel="Motif communiqué aux deux parties"
        onClose={() => setSheet(null)}
        onSubmit={async (note) => applied(await adminService.declineCancellation(order.id, note), 'Demande refusée')}
      />
      <ReasonSheet
        visible={sheet === 'release'}
        title="Payer le vendeur ?"
        message={`${order.seller?.full_name ?? 'Le vendeur'} sera crédité de ${formatPrice(order.item_price, order.currency)} et l’article sera marqué vendu. L’acheteur ne sera pas remboursé.`}
        confirmLabel="Valider la vente"
        reasonLabel="Raison de la décision"
        onClose={() => setSheet(null)}
        onSubmit={async (note) => applied(await adminService.releaseOrder(order.id, note), 'Vente validée : vendeur payé')}
      />
    </ScrollView>
  );
}

function Party({ title, party }: { title: string; party: AdminParty | null }) {
  return (
    <View className="gap-0.5 rounded-2xl border border-line p-4">
      <Text className="text-xs font-semibold uppercase text-muted">{title}</Text>
      <Text className="text-base font-semibold text-ink">{party?.full_name ?? '—'}</Text>
      {party ? (
        <Text className="text-sm text-muted" selectable>
          {party.email} · {party.phone}
        </Text>
      ) : null}
    </View>
  );
}

function Line({ label, value, strong = false }: { label: string; value: string; strong?: boolean }) {
  return (
    <View className="flex-row items-center justify-between gap-4">
      <Text className="text-sm text-muted">{label}</Text>
      <Text className={`flex-shrink text-right ${strong ? 'text-base font-extrabold text-navy' : 'text-sm font-medium text-ink'}`} numberOfLines={1} selectable>
        {value}
      </Text>
    </View>
  );
}
