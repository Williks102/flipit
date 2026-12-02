import { ActivityIndicator, Pressable, Text } from 'react-native';

interface ButtonProps {
  title: string;
  onPress: () => void;
  variant?: 'primary' | 'secondary' | 'danger';
  loading?: boolean;
  disabled?: boolean;
}

const containerStyles = {
  primary: 'bg-brand active:bg-brand-dark',
  secondary: 'bg-white border border-line active:bg-surface',
  danger: 'bg-white border border-red-300 active:bg-red-50',
} as const;

const textStyles = {
  primary: 'text-white',
  secondary: 'text-ink',
  danger: 'text-red-600',
} as const;

export function Button({ title, onPress, variant = 'primary', loading = false, disabled = false }: ButtonProps) {
  const inactive = disabled || loading;

  return (
    <Pressable
      accessibilityRole="button"
      accessibilityState={{ disabled: inactive, busy: loading }}
      disabled={inactive}
      onPress={onPress}
      className={`h-12 flex-row items-center justify-center rounded-xl px-4 ${containerStyles[variant]} ${inactive ? 'opacity-60' : ''}`}>
      {loading ? (
        <ActivityIndicator color={variant === 'primary' ? '#fff' : '#111827'} />
      ) : (
        <Text className={`text-base font-semibold ${textStyles[variant]}`}>{title}</Text>
      )}
    </Pressable>
  );
}
