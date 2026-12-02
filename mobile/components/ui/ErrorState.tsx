import { Ionicons } from '@expo/vector-icons';
import { Text, View } from 'react-native';

import { colors } from '@/lib/theme';
import { Button } from './Button';

export function ErrorState({ message, onRetry }: { message: string; onRetry: () => void }) {
  return (
    <View className="flex-1 items-center justify-center gap-4 bg-white p-8">
      <Ionicons name="cloud-offline-outline" size={48} color={colors.muted} />
      <Text className="text-center text-base text-muted">{message}</Text>
      <View className="w-48">
        <Button title="Réessayer" onPress={onRetry} variant="secondary" />
      </View>
    </View>
  );
}
