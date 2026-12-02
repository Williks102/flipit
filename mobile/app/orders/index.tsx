import { router, Stack } from 'expo-router';
import { useState } from 'react';
import { FlatList, Pressable, RefreshControl, Text, View } from 'react-native';

import { OrderRow } from '@/components/orders/OrderRow';
import { EmptyState } from '@/components/ui/EmptyState';
import { ErrorState } from '@/components/ui/ErrorState';
import { LoadingView } from '@/components/ui/LoadingView';
import { useOrders } from '@/hooks/useOrders';
import { colors } from '@/lib/theme';

type Tab = 'buyer' | 'seller';

export default function OrdersScreen() {
  const [tab, setTab] = useState<Tab>('buyer');
  const { data, isLoading, isError, error, refetch, isRefetching } = useOrders(tab);

  return (
    <View className="flex-1 bg-white">
      <Stack.Screen options={{ title: 'Mes commandes' }} />

      <View className="flex-row gap-2 px-4 pb-3 pt-3">
        {(['buyer', 'seller'] as const).map((value) => (
          <Pressable
            key={value}
            accessibilityRole="tab"
            accessibilityState={{ selected: tab === value }}
            onPress={() => setTab(value)}
            className={`flex-1 items-center rounded-full py-2.5 ${tab === value ? 'bg-navy' : 'bg-surface'}`}>
            <Text className={`text-sm font-semibold ${tab === value ? 'text-white' : 'text-navy'}`}>{value === 'buyer' ? 'Mes achats' : 'Mes ventes'}</Text>
          </Pressable>
        ))}
      </View>

      {isLoading ? (
        <LoadingView />
      ) : isError || !data ? (
        <ErrorState message={error?.message ?? 'Impossible de charger vos commandes.'} onRetry={() => void refetch()} />
      ) : data.length === 0 ? (
        <EmptyState
          icon={tab === 'buyer' ? 'bag-handle-outline' : 'cash-outline'}
          title={tab === 'buyer' ? 'Aucun achat' : 'Aucune vente'}
          message={
            tab === 'buyer'
              ? 'Vos achats apparaîtront ici, avec le code PIN à remettre au vendeur.'
              : 'Quand un acheteur paiera l’un de vos articles, la commande apparaîtra ici.'
          }
          actionLabel={tab === 'buyer' ? 'Explorer' : undefined}
          onAction={tab === 'buyer' ? () => router.navigate('/explore') : undefined}
        />
      ) : (
        <FlatList
          data={data}
          keyExtractor={(order) => order.id}
          contentContainerClassName="gap-3 px-4 pb-6"
          refreshControl={<RefreshControl refreshing={isRefetching} onRefresh={() => void refetch()} tintColor={colors.brand} />}
          renderItem={({ item }) => <OrderRow order={item} onPress={() => router.push({ pathname: '/orders/[id]', params: { id: item.id } })} />}
        />
      )}
    </View>
  );
}
