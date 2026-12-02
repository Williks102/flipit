import { Text, View } from 'react-native';

import { formatPrice } from '@/lib/format';

interface Row {
  label: string;
  value: number | string;
  strong?: boolean;
  hint?: string;
}

/** Détail des montants d'une commande ; la dernière ligne « strong » est le total. */
export function AmountRows({ rows, currency = 'XOF' }: { rows: Row[]; currency?: string }) {
  return (
    <View className="gap-2.5 rounded-2xl bg-surface p-4">
      {rows.map((row) => (
        <View key={row.label} className={row.strong ? 'mt-1 border-t border-line pt-3' : ''}>
          <View className="flex-row items-center justify-between gap-4">
            <Text className={row.strong ? 'text-base font-bold text-navy' : 'text-base text-muted'}>{row.label}</Text>
            <Text className={row.strong ? 'text-xl font-extrabold text-navy' : 'text-base font-medium text-ink'}>
              {formatPrice(row.value, currency)}
            </Text>
          </View>
          {row.hint ? <Text className="mt-0.5 text-xs text-muted">{row.hint}</Text> : null}
        </View>
      ))}
    </View>
  );
}
