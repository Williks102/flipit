import { Pressable, Text, View } from 'react-native';

interface ChipSelectProps<T extends string | number> {
  label: string;
  options: { value: T; label: string }[];
  value: T | null;
  onChange: (value: T) => void;
  error?: string;
}

/** Choix unique en pastilles (état de l'article, catégorie). */
export function ChipSelect<T extends string | number>({ label, options, value, onChange, error }: ChipSelectProps<T>) {
  return (
    <View className="gap-2">
      <Text className="text-sm font-medium text-navy">{label}</Text>
      <View className="flex-row flex-wrap gap-2">
        {options.map((option) => {
          const selected = option.value === value;
          return (
            <Pressable
              key={String(option.value)}
              accessibilityRole="radio"
              accessibilityState={{ selected }}
              accessibilityLabel={option.label}
              onPress={() => onChange(option.value)}
              className={`rounded-full border px-4 py-2.5 ${selected ? 'border-brand bg-brand' : 'border-line bg-white active:bg-surface'}`}>
              <Text className={`text-sm font-semibold ${selected ? 'text-white' : 'text-navy'}`}>{option.label}</Text>
            </Pressable>
          );
        })}
      </View>
      {error ? <Text className="text-sm text-danger">{error}</Text> : null}
    </View>
  );
}
