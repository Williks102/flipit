import { Text, View } from 'react-native';
import type { ReactNode } from 'react';

import { Wordmark } from './Wordmark';

interface ScreenHeaderProps {
  /** Titre de l'écran ; sans titre, le nom de l'application est affiché. */
  title?: string;
  subtitle?: string;
  right?: ReactNode;
}

/** En-tête commun des écrans principaux : même espacement et même hiérarchie partout. */
export function ScreenHeader({ title, subtitle, right }: ScreenHeaderProps) {
  return (
    <View className="flex-row items-center justify-between gap-3 px-4 pb-3 pt-2">
      <View className="flex-1 gap-0.5">
        {title ? (
          <Text className="text-3xl font-extrabold text-navy" accessibilityRole="header" numberOfLines={1}>
            {title}
          </Text>
        ) : (
          <Wordmark />
        )}
        {subtitle ? <Text className="text-sm text-muted">{subtitle}</Text> : null}
      </View>
      {right}
    </View>
  );
}
