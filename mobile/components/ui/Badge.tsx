import { Text, View } from 'react-native';

type Tone = 'success' | 'warning' | 'neutral' | 'brand';

const container: Record<Tone, string> = {
  success: 'bg-green-100',
  warning: 'bg-amber-100',
  neutral: 'bg-surface border border-line',
  brand: 'bg-brand-soft',
};
const label: Record<Tone, string> = {
  success: 'text-green-700',
  warning: 'text-amber-700',
  neutral: 'text-muted',
  brand: 'text-brand',
};

export function Badge({ text, tone = 'neutral' }: { text: string; tone?: Tone }) {
  return (
    <View className={`self-start rounded-full px-2.5 py-1 ${container[tone]}`}>
      <Text className={`text-xs font-semibold ${label[tone]}`}>{text}</Text>
    </View>
  );
}
