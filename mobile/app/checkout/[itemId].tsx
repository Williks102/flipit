import { Ionicons } from '@expo/vector-icons';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Image } from 'expo-image';
import * as WebBrowser from 'expo-web-browser';
import { router, Stack, useLocalSearchParams } from 'expo-router';
import { useState } from 'react';
import { ScrollView, Text, View } from 'react-native';

import { AmountRows } from '@/components/orders/AmountRows';
import { Button } from '@/components/ui/Button';
import { ErrorState } from '@/components/ui/ErrorState';
import { LoadingView } from '@/components/ui/LoadingView';
import { ORDERS_KEY } from '@/hooks/useOrders';
import { useItem } from '@/hooks/useItem';
import { formatPrice } from '@/lib/format';
import { colors } from '@/lib/theme';
import { ApiError } from '@/services/api';
import { ordersService } from '@/services/orders';

/**
 * Récapitulatif avant paiement. Les montants viennent du serveur (aperçu identique à ce qui sera facturé,
 * prix négocié compris) : l'application ne recalcule jamais les frais.
 */
export default function CheckoutScreen() {
  const { itemId } = useLocalSearchParams<{ itemId: string }>();
  const queryClient = useQueryClient();
  const item = useItem(itemId);
  const quote = useQuery({
    queryKey: ['quote', itemId],
    queryFn: () => ordersService.quote(itemId),
    enabled: !!itemId,
    // Un aperçu périmé serait trompeur (offre acceptée entre-temps, article vendu…) : toujours recalculé
    staleTime: 0,
    gcTime: 0,
    retry: false,
  });
  const [paying, setPaying] = useState(false);
  const [error, setError] = useState<string | null>(null);

  if (item.isLoading || quote.isLoading) return <LoadingView />;

  if (quote.isError || item.isError || !quote.data || !item.data) {
    const message = quote.error instanceof ApiError ? quote.error.message : 'Impossible de préparer le paiement.';
    return (
      <View className="flex-1 bg-white">
        <Stack.Screen options={{ title: 'Paiement' }} />
        <ErrorState message={message} onRetry={() => void quote.refetch()} />
      </View>
    );
  }

  const q = quote.data;
  const product = item.data;

  async function pay() {
    setPaying(true);
    setError(null);
    try {
      const { data: order, authorization_url: url } = await ordersService.checkout(itemId);
      void queryClient.invalidateQueries({ queryKey: ORDERS_KEY });
      // La page de paiement Paystack s'ouvre dans le navigateur du téléphone ; au retour, l'écran de la
      // commande interroge le serveur jusqu'à la confirmation du paiement par le webhook.
      await WebBrowser.openBrowserAsync(url);
      router.replace({ pathname: '/orders/[id]', params: { id: order.id } });
    } catch (e) {
      setError(e instanceof ApiError ? e.message : 'Paiement impossible. Réessayez.');
      setPaying(false);
    }
  }

  return (
    <View className="flex-1 bg-white">
      <Stack.Screen options={{ title: 'Paiement' }} />

      <ScrollView contentContainerClassName="gap-5 p-4 pb-6">
        <View className="flex-row items-center gap-3 rounded-2xl border border-line p-3">
          {product.images[0] ? <Image source={{ uri: product.images[0].thumb_url }} contentFit="cover" style={{ width: 64, height: 80, borderRadius: 12 }} /> : null}
          <View className="flex-1 gap-0.5">
            <Text className="text-base font-semibold text-ink" numberOfLines={2}>
              {product.title}
            </Text>
            {product.seller ? <Text className="text-sm text-muted">Vendu par {product.seller.full_name}</Text> : null}
          </View>
        </View>

        {q.negotiated ? (
          <View className="flex-row items-center gap-3 rounded-2xl bg-green-50 p-4">
            <Ionicons name="pricetag" size={22} color={colors.success} />
            <Text className="flex-1 text-sm text-green-800">
              Prix négocié : <Text className="font-bold">{formatPrice(q.item_price, q.currency)}</Text> au lieu de {formatPrice(q.list_price, q.currency)}.
            </Text>
          </View>
        ) : null}

        <AmountRows
          currency={q.currency}
          rows={[
            { label: 'Article', value: q.item_price },
            { label: 'Protection acheteur', value: q.buyer_protection_fee, hint: 'Votre argent est bloqué jusqu’à la remise de l’article.' },
            ...(q.delivery_fee > 0 ? [{ label: 'Livraison', value: q.delivery_fee }] : []),
            { label: 'Total à payer', value: q.total, strong: true },
          ]}
        />

        <View className="gap-3 rounded-2xl border border-line p-4">
          <View className="flex-row items-start gap-3">
            <Ionicons name="shield-checkmark" size={22} color={colors.navy} />
            <Text className="flex-1 text-sm leading-5 text-ink">
              <Text className="font-bold text-navy">Paiement sécurisé.</Text> Le vendeur n’est payé qu’après la remise de l’article, quand il saisit votre code PIN. Vous recevrez ce code après le paiement.
            </Text>
          </View>
          <View className="flex-row items-start gap-3">
            <Ionicons name="phone-portrait-outline" size={22} color={colors.navy} />
            <Text className="flex-1 text-sm leading-5 text-ink">Paiement par Mobile Money ou carte, sur la page sécurisée de Paystack.</Text>
          </View>
        </View>

        {error ? <Text className="text-center text-sm text-danger">{error}</Text> : null}
      </ScrollView>

      <View className="border-t border-line bg-white px-4 py-3">
        <Button title={`Payer ${formatPrice(q.total, q.currency)}`} icon="lock-closed" onPress={pay} loading={paying} />
      </View>
    </View>
  );
}
