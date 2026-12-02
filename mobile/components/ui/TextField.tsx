import { Text, TextInput, View, type TextInputProps } from 'react-native';

import { colors } from '@/lib/theme';

interface TextFieldProps extends TextInputProps {
  label: string;
  error?: string;
}

export function TextField({ label, error, ...inputProps }: TextFieldProps) {
  return (
    <View className="gap-1.5">
      <Text className="text-sm font-medium text-navy">{label}</Text>
      <TextInput
        placeholderTextColor={colors.muted}
        accessibilityLabel={label}
        className={`h-12 rounded-xl border bg-white px-4 text-base text-ink ${error ? 'border-red-400' : 'border-line'}`}
        {...inputProps}
      />
      {error ? <Text className="text-sm text-red-600">{error}</Text> : null}
    </View>
  );
}
