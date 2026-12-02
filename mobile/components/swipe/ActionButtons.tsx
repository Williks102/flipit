import { Ionicons } from '@expo/vector-icons';
import { Pressable, View } from 'react-native';

import { colors } from '@/lib/theme';

interface ActionButtonsProps {
  onRewind: () => void;
  onPass: () => void;
  onSuperLike: () => void;
  onLike: () => void;
  canRewind: boolean;
  disabled?: boolean;
}

export function ActionButtons({ onRewind, onPass, onSuperLike, onLike, canRewind, disabled = false }: ActionButtonsProps) {
  return (
    <View className="flex-row items-center justify-center gap-5 py-4">
      <RoundButton
        label="Annuler le dernier swipe"
        icon="arrow-undo"
        color={colors.warning}
        size="small"
        onPress={onRewind}
        disabled={!canRewind}
      />
      <RoundButton label="Passer" icon="close" color="#ef4444" size="large" onPress={onPass} disabled={disabled} />
      <RoundButton label="Super like" icon="star" color={colors.info} size="small" onPress={onSuperLike} disabled={disabled} />
      <RoundButton label="J’aime" icon="heart" color="#22c55e" size="large" onPress={onLike} disabled={disabled} />
    </View>
  );
}

function RoundButton({
  label,
  icon,
  color,
  size,
  onPress,
  disabled,
}: {
  label: string;
  icon: keyof typeof Ionicons.glyphMap;
  color: string;
  size: 'small' | 'large';
  onPress: () => void;
  disabled?: boolean;
}) {
  const dimension = size === 'large' ? 64 : 48;

  return (
    <Pressable
      accessibilityRole="button"
      accessibilityLabel={label}
      accessibilityState={{ disabled: !!disabled }}
      disabled={disabled}
      onPress={onPress}
      className={`items-center justify-center rounded-full border border-line bg-white shadow-sm active:bg-surface ${disabled ? 'opacity-40' : ''}`}
      style={{ width: dimension, height: dimension }}>
      <Ionicons name={icon} size={size === 'large' ? 30 : 22} color={color} />
    </Pressable>
  );
}
