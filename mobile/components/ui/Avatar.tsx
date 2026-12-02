import { Image } from 'expo-image';
import { Text, View } from 'react-native';

export function Avatar({ name, uri, size = 48 }: { name: string; uri?: string | null; size?: number }) {
  return (
    <View
      className="items-center justify-center overflow-hidden rounded-full bg-navy-soft"
      style={{ width: size, height: size }}
      accessibilityLabel={name}>
      {uri ? (
        <Image source={{ uri }} style={{ width: size, height: size }} contentFit="cover" />
      ) : (
        <Text className="font-bold text-navy" style={{ fontSize: size * 0.42 }}>
          {name.charAt(0).toUpperCase()}
        </Text>
      )}
    </View>
  );
}
