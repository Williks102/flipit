import { Ionicons } from '@expo/vector-icons';
import { router } from 'expo-router';
import { useState, type ReactNode } from 'react';
import { Pressable, ScrollView, Text, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';

import { Avatar } from '@/components/ui/Avatar';
import { Button } from '@/components/ui/Button';
import { ReasonSheet } from '@/components/ui/ReasonSheet';
import { ScreenHeader } from '@/components/ui/ScreenHeader';
import { useAuth } from '@/hooks/useAuth';
import { useOrders } from '@/hooks/useOrders';
import { formatPrice } from '@/lib/format';
import { colors } from '@/lib/theme';
import { authService } from '@/services/auth';

export default function ProfileScreen() {
  const { user, signOut } = useAuth();
  const [loading, setLoading] = useState(false);
  const [deleteOpen, setDeleteOpen] = useState(false);
  const orders = useOrders();
  // Ventes payées dont l'article attend d'être remis : l'action la plus urgente d'un vendeur
  const toHandOver = (orders.data ?? []).filter((o) => o.role === 'seller' && o.status === 'paid_in_escrow').length;

  if (!user) return null;

  return (
    <SafeAreaView edges={['top']} className="flex-1 bg-white">
      <ScreenHeader title="Profil" />

      <ScrollView contentContainerClassName="gap-5 px-4 pb-8">
        <View className="flex-row items-center gap-4 rounded-2xl bg-surface p-4">
          <Avatar name={user.full_name} uri={user.avatar_url} size={64} />
          <View className="flex-1 gap-0.5">
            <View className="flex-row items-center gap-1">
              <Text className="flex-shrink text-xl font-bold text-navy" numberOfLines={1}>
                {user.full_name}
              </Text>
              {user.is_verified ? <Ionicons name="checkmark-circle" size={18} color={colors.brand} accessibilityLabel="Vendeur vérifié" /> : null}
            </View>
            <Text className="text-sm text-muted" numberOfLines={1}>
              {[user.commune, user.city].filter(Boolean).join(', ')}
            </Text>
            <View className="flex-row items-center gap-1">
              <Ionicons name="star" size={14} color={colors.star} />
              <Text className="text-sm font-semibold text-ink">{user.rating}</Text>
              <Text className="text-sm text-muted">· {user.reviews_count} avis</Text>
            </View>
          </View>
        </View>

        <Pressable
          accessibilityRole="button"
          accessibilityLabel={`Portefeuille : ${formatPrice(user.wallet_balance)}. Retirer mes gains`}
          onPress={() => router.push('/wallet')}
          className="gap-1 rounded-2xl bg-navy p-4 active:opacity-90">
          <Text className="text-sm text-white/70">Solde du portefeuille</Text>
          <Text className="text-3xl font-extrabold text-white">{formatPrice(user.wallet_balance)}</Text>
          <View className="flex-row items-center justify-between">
            <Text className="text-xs text-white/60">Crédité à chaque vente confirmée par code PIN.</Text>
            <View className="flex-row items-center gap-1">
              <Text className="text-sm font-semibold text-white">Retirer</Text>
              <Ionicons name="chevron-forward" size={16} color="#fff" />
            </View>
          </View>
        </Pressable>

        <View className="overflow-hidden rounded-2xl border border-line">
          <MenuRow icon="add-circle-outline" label="Vendre un article" onPress={() => router.push('/sell')} />
          <MenuRow
            icon="receipt-outline"
            label="Mes commandes"
            badge={toHandOver > 0 ? `${toHandOver} à remettre` : undefined}
            onPress={() => router.push('/orders')}
          />
          <MenuRow icon="pricetags-outline" label="Mes articles" onPress={() => router.push('/my-items')} />
          <MenuRow icon="heart-outline" label="Mes favoris" onPress={() => router.navigate('/favorites')} />
          <MenuRow
            icon="shield-checkmark-outline"
            label="Vendeur vérifié"
            badge={user.verification_status === 'pending' ? 'En cours' : user.is_verified ? 'Vérifié' : undefined}
            onPress={() => router.push('/verification')}
          />
          <MenuRow icon="star-outline" label="Mon profil public" onPress={() => router.push({ pathname: '/users/[id]', params: { id: user.id } })} last />
        </View>

        {user.is_admin ? (
          <View className="overflow-hidden rounded-2xl border border-navy">
            <MenuRow icon="shield-checkmark-outline" label="Administration" onPress={() => router.push('/admin')} last />
          </View>
        ) : null}

        <View className="gap-3 rounded-2xl bg-surface p-4">
          <InfoRow label="E-mail" value={user.email} />
          <InfoRow label="Téléphone" value={user.phone} />
        </View>

        <View className="overflow-hidden rounded-2xl border border-line">
          <MenuRow icon="document-text-outline" label="Conditions d’utilisation" onPress={() => router.push({ pathname: '/legal/[doc]', params: { doc: 'terms' } })} />
          <MenuRow icon="lock-closed-outline" label="Politique de confidentialité" onPress={() => router.push({ pathname: '/legal/[doc]', params: { doc: 'privacy' } })} last />
        </View>

        <Button
          title="Se déconnecter"
          variant="danger"
          icon="log-out-outline"
          loading={loading}
          onPress={async () => {
            setLoading(true);
            await signOut();
          }}
        />
        <Button title="Supprimer mon compte" variant="ghost" size="sm" icon="trash-outline" onPress={() => setDeleteOpen(true)} />
      </ScrollView>

      <ReasonSheet
        visible={deleteOpen}
        title="Supprimer mon compte ?"
        message="Cette action est définitive : vos articles en ligne sont retirés et vos données personnelles effacées. Impossible tant qu’un solde, un retrait ou une vente est en cours."
        confirmLabel="Supprimer définitivement"
        destructive
        reasonLabel="Votre mot de passe"
        minLength={1}
        secureReason
        onClose={() => setDeleteOpen(false)}
        onSubmit={async (password) => {
          await authService.deleteAccount(password);
          await signOut();
        }}
      />
    </SafeAreaView>
  );
}

function MenuRow({ icon, label, onPress, last = false, badge }: { icon: keyof typeof Ionicons.glyphMap; label: string; onPress: () => void; last?: boolean; badge?: string }): ReactNode {
  return (
    <Pressable
      accessibilityRole="button"
      onPress={onPress}
      className={`flex-row items-center gap-3 bg-white px-4 py-4 active:bg-surface ${last ? '' : 'border-b border-line'}`}>
      <Ionicons name={icon} size={22} color={colors.navy} />
      <Text className="flex-1 text-base font-medium text-ink">{label}</Text>
      {badge ? <Text className="rounded-full bg-brand px-2.5 py-1 text-xs font-bold text-white">{badge}</Text> : null}
      <Ionicons name="chevron-forward" size={18} color={colors.muted} />
    </Pressable>
  );
}

function InfoRow({ label, value }: { label: string; value: string }) {
  return (
    <View className="flex-row items-center justify-between gap-4">
      <Text className="text-muted">{label}</Text>
      <Text className="flex-shrink font-medium text-ink" numberOfLines={1}>
        {value}
      </Text>
    </View>
  );
}
