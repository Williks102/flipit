import { ActivityIndicator, View } from 'react-native';

import { colors } from '@/lib/theme';

export function LoadingView() {
  return (
    <View className="flex-1 items-center justify-center bg-white" accessibilityRole="progressbar">
      <ActivityIndicator size="large" color={colors.brand} />
    </View>
  );
}
