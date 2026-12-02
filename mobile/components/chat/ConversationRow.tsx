import { Image } from 'expo-image';
import { Pressable, Text, View } from 'react-native';

import { Avatar } from '@/components/ui/Avatar';
import { formatMessageTime, messagePreview } from '@/lib/format';
import type { ConversationSummary } from '@/lib/types';

export function ConversationRow({ conversation, viewerId, onPress }: { conversation: ConversationSummary; viewerId: string; onPress: () => void }) {
  const { item, other_user: other } = conversation;

  return (
    <Pressable
      accessibilityRole="button"
      accessibilityLabel={`Conversation avec ${other.full_name} à propos de ${item.title}`}
      onPress={onPress}
      className="flex-row items-center gap-3 border-b border-line bg-white px-4 py-3 active:bg-surface">
      <Avatar name={other.full_name} uri={other.avatar_url} size={52} />
      <View className="flex-1 gap-0.5">
        <View className="flex-row items-center justify-between gap-2">
          <Text className="flex-1 text-base font-semibold text-ink" numberOfLines={1}>
            {other.full_name}
          </Text>
          <Text className="text-xs text-muted">{formatMessageTime(conversation.last_message_at)}</Text>
        </View>
        <Text className="text-xs font-medium text-brand" numberOfLines={1}>
          {conversation.role === 'seller' ? 'Votre article · ' : ''}
          {item.title}
        </Text>
        <Text className="text-sm text-muted" numberOfLines={1}>
          {messagePreview(conversation.last_message, viewerId)}
        </Text>
      </View>
      {item.thumb_url ? <Image source={{ uri: item.thumb_url }} contentFit="cover" style={{ width: 44, height: 55, borderRadius: 8 }} /> : null}
    </Pressable>
  );
}
