import { Ionicons } from '@expo/vector-icons';
import { ActivityIndicator, Pressable, Text } from 'react-native';

import { colors } from '@/lib/theme';

interface ButtonProps {
  title: string;
  onPress: () => void;
  variant?: 'primary' | 'secondary' | 'ghost' | 'danger';
  size?: 'md' | 'sm';
  icon?: keyof typeof Ionicons.glyphMap;
  loading?: boolean;
  disabled?: boolean;
  /** Libellé lu par les lecteurs d'écran quand le texte visible est trop court (« Accepter » → « Accepter l'offre »). */
  accessibilityLabelOverride?: string;
}

const containerStyles = {
  primary: 'bg-brand active:bg-brand-dark',
  secondary: 'bg-white border border-line active:bg-surface',
  ghost: 'bg-transparent active:bg-brand-soft',
  danger: 'bg-white border border-red-300 active:bg-red-50',
} as const;

const textStyles = {
  primary: 'text-white',
  secondary: 'text-navy',
  ghost: 'text-brand',
  danger: 'text-danger',
} as const;

const iconColors = { primary: colors.white, secondary: colors.navy, ghost: colors.brand, danger: colors.danger } as const;

export function Button({ title, onPress, variant = 'primary', size = 'md', icon, loading = false, disabled = false, accessibilityLabelOverride }: ButtonProps) {
  const inactive = disabled || loading;

  return (
    <Pressable
      accessibilityRole="button"
      accessibilityLabel={accessibilityLabelOverride ?? title}
      accessibilityState={{ disabled: inactive, busy: loading }}
      disabled={inactive}
      onPress={onPress}
      className={`flex-row items-center justify-center gap-2 rounded-xl px-4 ${size === 'md' ? 'h-12' : 'h-9'} ${containerStyles[variant]} ${inactive ? 'opacity-60' : ''}`}>
      {loading ? (
        <ActivityIndicator color={iconColors[variant]} />
      ) : (
        <>
          {icon ? <Ionicons name={icon} size={size === 'md' ? 20 : 16} color={iconColors[variant]} /> : null}
          <Text className={`font-semibold ${size === 'md' ? 'text-base' : 'text-sm'} ${textStyles[variant]}`}>{title}</Text>
        </>
      )}
    </Pressable>
  );
}
