import { Ionicons } from '@expo/vector-icons';
import { Stack, useLocalSearchParams } from 'expo-router';
import { useQuery } from '@tanstack/react-query';
import { useState } from 'react';
import { ScrollView, Text, View } from 'react-native';

import { Avatar } from '@/components/ui/Avatar';
import { Button } from '@/components/ui/Button';
import { ErrorState } from '@/components/ui/ErrorState';
import { LoadingView } from '@/components/ui/LoadingView';
import { ReportSheet } from '@/components/ui/ReportSheet';
import { useAuth } from '@/hooks/useAuth';
import { useToast } from '@/hooks/useToast';
import { colors } from '@/lib/theme';
import { trustService } from '@/services/trust';

/** Profil public d'un membre : note, badge vérifié, avis reçus, signalement. */
export default function PublicProfileScreen() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const { user: me } = useAuth();
  const toast = useToast();
  const [reportOpen, setReportOpen] = useState(false);
  const { data, isLoading, isError, error, refetch } = useQuery({ queryKey: ['public-profile', id], queryFn: () => trustService.profile(id), enabled: !!id });

  if (isLoading) return <LoadingView />;
  if (isError || !data) return <ErrorState message={error?.message ?? 'Profil introuvable.'} onRetry={() => void refetch()} />;

  const { user, reviews } = data;

  return (
    <ScrollView className="flex-1 bg-white" contentContainerClassName="gap-5 p-4 pb-10">
      <Stack.Screen options={{ title: user.full_name }} />

      <View className="items-center gap-2 rounded-2xl bg-surface p-5">
        <Avatar name={user.full_name} uri={user.avatar_url} size={80} />
        <View className="flex-row items-center gap-1.5">
          <Text className="text-xl font-bold text-navy">{user.full_name}</Text>
          {user.is_verified ? <Ionicons name="checkmark-circle" size={20} color={colors.brand} accessibilityLabel="Vendeur vérifié" /> : null}
        </View>
        {user.is_verified ? <Text className="text-sm font-semibold text-brand">Identité vérifiée</Text> : null}
        <Text className="text-sm text-muted">{user.city} · membre depuis {new Date(user.member_since).getFullYear()}</Text>
        <View className="flex-row items-center gap-1">
          <Ionicons name="star" size={16} color={colors.star} />
          <Text className="font-semibold text-ink">{user.reviews_count > 0 ? user.rating : '—'}</Text>
          <Text className="text-muted">· {user.reviews_count} avis</Text>
        </View>
      </View>

      <View className="gap-3">
        <Text className="text-lg font-bold text-navy">Avis reçus</Text>
        {reviews.length === 0 ? <Text className="text-muted">Pas encore d’avis.</Text> : null}
        {reviews.map((r) => (
          <View key={r.id} className="gap-1.5 rounded-2xl border border-line p-3">
            <View className="flex-row items-center gap-2">
              <Avatar name={r.reviewer.full_name ?? '?'} uri={r.reviewer.avatar_url} size={28} />
              <Text className="flex-1 text-sm font-semibold text-ink" numberOfLines={1}>{r.reviewer.full_name ?? 'Membre'}</Text>
              <View className="flex-row" accessibilityLabel={`${r.rating} sur 5`}>
                {[1, 2, 3, 4, 5].map((n) => (
                  <Ionicons key={n} name={r.rating >= n ? 'star' : 'star-outline'} size={14} color={colors.star} />
                ))}
              </View>
            </View>
            {r.comment ? <Text className="text-base text-ink">{r.comment}</Text> : null}
          </View>
        ))}
      </View>

      {me && me.id !== user.id ? <Button title="Signaler cet utilisateur" variant="ghost" size="sm" icon="flag-outline" onPress={() => setReportOpen(true)} /> : null}

      <ReportSheet
        visible={reportOpen}
        targetType="user"
        targetId={user.id}
        onClose={() => setReportOpen(false)}
        onDone={(message) => {
          setReportOpen(false);
          toast.show({ message, icon: 'checkmark-circle', iconColor: '#22c55e' });
        }}
      />
    </ScrollView>
  );
}
