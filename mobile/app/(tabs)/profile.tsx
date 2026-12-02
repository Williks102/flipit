import { Text, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import { useState } from 'react';

import { Button } from '@/components/ui/Button';
import { useAuth } from '@/hooks/useAuth';
import { formatPrice } from '@/lib/format';

export default function ProfileScreen() {
  const { user, signOut } = useAuth();
  const [loading, setLoading] = useState(false);

  if (!user) return null;

  return (
    <SafeAreaView edges={['top']} className="flex-1 bg-white">
      <View className="gap-6 p-4">
        <View className="items-center gap-2 pt-6">
          <View className="h-20 w-20 items-center justify-center rounded-full bg-brand/10">
            <Text className="text-3xl font-bold text-brand">{user.full_name.charAt(0).toUpperCase()}</Text>
          </View>
          <Text className="text-2xl font-bold text-ink">{user.full_name}</Text>
          <Text className="text-muted">
            {user.commune ? `${user.commune}, ` : ''}
            {user.city}
          </Text>
        </View>

        <View className="gap-3 rounded-2xl bg-surface p-4">
          <Row label="Note" value={`${user.rating} / 5`} />
          <Row label="Solde du portefeuille" value={formatPrice(user.wallet_balance)} />
          <Row label="E-mail" value={user.email} />
          <Row label="Téléphone" value={user.phone} />
        </View>

        <Button
          title="Se déconnecter"
          variant="danger"
          loading={loading}
          onPress={async () => {
            setLoading(true);
            await signOut();
          }}
        />
      </View>
    </SafeAreaView>
  );
}

function Row({ label, value }: { label: string; value: string }) {
  return (
    <View className="flex-row items-center justify-between gap-4">
      <Text className="text-muted">{label}</Text>
      <Text className="flex-shrink font-medium text-ink" numberOfLines={1}>
        {value}
      </Text>
    </View>
  );
}
