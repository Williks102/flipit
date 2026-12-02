import { Image } from 'expo-image';
import { Pressable, Text, View } from 'react-native';

import { Avatar } from '@/components/ui/Avatar';
import { formatMessageTime, messagePreview } from '@/lib/format';
import type { ConversationSummary } from '@/lib/types';

export function ConversationRow({ conversation, viewerId, onPress }: { conversation: ConversationSummary; viewerId: string; onPress: () => void }) {
  const { item, other_user: other } = conversation;
  const unread = conversation.unread_count > 0;

  return (
    <Pressable
      accessibilityRole="button"
      accessibilityLabel={`Conversation avec ${other.full_name} à propos de ${item.title}${unread ? `, ${conversation.unread_count} non lu${conversation.unread_count > 1 ? 's' : ''}` : ''}`}
      onPress={onPress}
      className={`flex-row items-center gap-3 border-b border-line px-4 py-3 active:bg-surface ${unread ? 'bg-brand-soft/60' : 'bg-white'}`}>
      <Avatar name={other.full_name} uri={other.avatar_url} size={52} />
      <View className="flex-1 gap-0.5">
        <View className="flex-row items-center justify-between gap-2">
          <Text className={`flex-1 text-base text-ink ${unread ? 'font-extrabold' : 'font-semibold'}`} numberOfLines={1}>
            {other.full_name}
          </Text>
          <Text className={`text-xs ${unread ? 'font-bold text-brand' : 'text-muted'}`}>{formatMessageTime(conversation.last_message_at)}</Text>
        </View>
        <Text className="text-xs font-medium text-brand" numberOfLines={1}>
          {conversation.role === 'seller' ? 'Votre article · ' : ''}
          {item.title}
        </Text>
        <View className="flex-row items-center gap-2">
          <Text className={`flex-1 text-sm ${unread ? 'font-semibold text-ink' : 'text-muted'}`} numberOfLines={1}>
            {messagePreview(conversation.last_message, viewerId)}
          </Text>
          {unread ? (
            <View className="min-w-5 items-center rounded-full bg-brand px-1.5 py-0.5">
              <Text className="text-xs font-bold text-white">{conversation.unread_count > 99 ? '99+' : conversation.unread_count}</Text>
            </View>
          ) : null}
        </View>
      </View>
      {item.thumb_url ? <Image source={{ uri: item.thumb_url }} contentFit="cover" style={{ width: 44, height: 55, borderRadius: 8 }} /> : null}
    </Pressable>
  );
}
