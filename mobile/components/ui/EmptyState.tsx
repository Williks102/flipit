import { Ionicons } from '@expo/vector-icons';
import { Text, View } from 'react-native';

import { colors } from '@/lib/theme';
import { Button } from './Button';

interface EmptyStateProps {
  icon: keyof typeof Ionicons.glyphMap;
  title: string;
  message?: string;
  actionLabel?: string;
  onAction?: () => void;
}

/** État « rien à afficher » : explique pourquoi c'est vide et propose la suite logique. */
export function EmptyState({ icon, title, message, actionLabel, onAction }: EmptyStateProps) {
  return (
    <View className="flex-1 items-center justify-center gap-3 p-8">
      <View className="h-20 w-20 items-center justify-center rounded-full bg-brand-soft">
        <Ionicons name={icon} size={36} color={colors.brand} />
      </View>
      <Text className="text-center text-xl font-bold text-navy">{title}</Text>
      {message ? <Text className="text-center text-base leading-6 text-muted">{message}</Text> : null}
      {actionLabel && onAction ? (
        <View className="mt-2 w-56">
          <Button title={actionLabel} onPress={onAction} />
        </View>
      ) : null}
    </View>
  );
}
