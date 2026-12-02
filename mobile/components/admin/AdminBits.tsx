import { Ionicons } from '@expo/vector-icons';
import { useEffect, useState } from 'react';
import { Pressable, ScrollView, Text, TextInput, View } from 'react-native';

import { colors } from '@/lib/theme';

/** Valeur qui ne change qu'après une pause de frappe : évite une requête à chaque lettre d'une recherche. */
export function useDebounced<T>(value: T, delayMs = 400): T {
  const [debounced, setDebounced] = useState(value);
  useEffect(() => {
    const timer = setTimeout(() => setDebounced(value), delayMs);
    return () => clearTimeout(timer);
  }, [value, delayMs]);
  return debounced;
}

export function SearchBox({ value, onChangeText, placeholder }: { value: string; onChangeText: (text: string) => void; placeholder: string }) {
  return (
    <View className="mx-4 flex-row items-center gap-2 rounded-xl border border-line bg-white px-3">
      <Ionicons name="search" size={18} color={colors.muted} />
      <TextInput
        accessibilityLabel={placeholder}
        value={value}
        onChangeText={onChangeText}
        placeholder={placeholder}
        placeholderTextColor={colors.muted}
        autoCapitalize="none"
        autoCorrect={false}
        className="h-11 flex-1 text-base text-ink"
      />
    </View>
  );
}

/** Filtres horizontaux (un seul actif). */
export function FilterBar<T extends string>({ options, value, onChange }: { options: { value: T; label: string }[]; value: T; onChange: (value: T) => void }) {
  return (
    <ScrollView horizontal showsHorizontalScrollIndicator={false} style={{ flexGrow: 0 }} contentContainerClassName="items-center gap-2 px-4 py-3">
      {options.map((option) => {
        const selected = option.value === value;
        return (
          <Pressable
            key={option.value}
            accessibilityRole="tab"
            accessibilityState={{ selected }}
            accessibilityLabel={option.label}
            onPress={() => onChange(option.value)}
            className={`rounded-full px-4 py-2 ${selected ? 'bg-navy' : 'bg-surface'}`}>
            <Text className={`text-sm font-semibold ${selected ? 'text-white' : 'text-navy'}`}>{option.label}</Text>
          </Pressable>
        );
      })}
    </ScrollView>
  );
}

export function StatCard({ label, value, tone = 'default', onPress }: { label: string; value: string | number; tone?: 'default' | 'alert' | 'money'; onPress?: () => void }) {
  const palette = {
    default: 'border-line bg-white',
    alert: 'border-amber-300 bg-amber-50',
    money: 'border-navy bg-navy',
  }[tone];

  const content = (
    <View className={`min-h-24 justify-between gap-2 rounded-2xl border p-3 ${palette}`}>
      <Text className={`text-xs leading-4 ${tone === 'money' ? 'text-white/70' : 'text-muted'}`}>{label}</Text>
      <Text
        numberOfLines={1}
        adjustsFontSizeToFit
        minimumFontScale={0.6}
        className={`text-xl font-extrabold ${tone === 'money' ? 'text-white' : tone === 'alert' ? 'text-amber-800' : 'text-navy'}`}>
        {value}
      </Text>
    </View>
  );

  return onPress ? (
    <Pressable accessibilityRole="button" accessibilityLabel={`${label} : ${value}`} onPress={onPress} style={{ flexGrow: 1, flexBasis: '46%' }} className="active:opacity-80">
      {content}
    </Pressable>
  ) : (
    <View style={{ flexGrow: 1, flexBasis: '46%' }}>{content}</View>
  );
}

export function LoadMore({ visible, loading, onPress }: { visible: boolean; loading: boolean; onPress: () => void }) {
  if (!visible) return null;
  return (
    <Pressable accessibilityRole="button" onPress={onPress} disabled={loading} className="mx-4 my-3 items-center rounded-xl border border-line py-3 active:bg-surface">
      <Text className="text-sm font-semibold text-navy">{loading ? 'Chargement…' : 'Charger plus'}</Text>
    </Pressable>
  );
}
