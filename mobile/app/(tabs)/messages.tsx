import { router } from 'expo-router';
import { FlatList, RefreshControl } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';

import { ConversationRow } from '@/components/chat/ConversationRow';
import { EmptyState } from '@/components/ui/EmptyState';
import { ErrorState } from '@/components/ui/ErrorState';
import { LoadingView } from '@/components/ui/LoadingView';
import { ScreenHeader } from '@/components/ui/ScreenHeader';
import { useAuth } from '@/hooks/useAuth';
import { useConversations } from '@/hooks/useConversations';
import { colors } from '@/lib/theme';

export default function MessagesScreen() {
  const { user } = useAuth();
  const { data, isLoading, isError, error, refetch, isRefetching } = useConversations();

  if (isLoading) return <LoadingView />;
  if (isError || !data) return <ErrorState message={error?.message ?? 'Impossible de charger vos messages.'} onRetry={() => void refetch()} />;

  return (
    <SafeAreaView edges={['top']} className="flex-1 bg-white">
      <ScreenHeader title="Messages" />

      {data.length === 0 ? (
        <EmptyState
          icon="chatbubbles-outline"
          title="Aucune conversation"
          message="Touchez « Discuter » ou « Faire une offre » sur la fiche d’un article pour contacter son vendeur."
          actionLabel="Explorer"
          onAction={() => router.navigate('/explore')}
        />
      ) : (
        <FlatList
          data={data}
          keyExtractor={(conversation) => conversation.id}
          refreshControl={<RefreshControl refreshing={isRefetching} onRefresh={() => void refetch()} tintColor={colors.brand} />}
          renderItem={({ item }) => (
            <ConversationRow
              conversation={item}
              viewerId={user?.id ?? ''}
              onPress={() => router.push({ pathname: '/chat/[id]', params: { id: item.id } })}
            />
          )}
        />
      )}
    </SafeAreaView>
  );
}
