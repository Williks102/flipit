import { Stack, useLocalSearchParams } from 'expo-router';
import { ScrollView, Text, View } from 'react-native';

import { PRIVACY, TERMS } from '@/lib/legal';

/** Conditions d'utilisation (`/legal/terms`) et politique de confidentialité (`/legal/privacy`). Accessible sans connexion. */
export default function LegalScreen() {
  const { doc } = useLocalSearchParams<{ doc: string }>();
  const isPrivacy = doc === 'privacy';
  const title = isPrivacy ? 'Politique de confidentialité' : 'Conditions d’utilisation';

  return (
    <ScrollView className="flex-1 bg-white" contentContainerClassName="gap-5 p-5 pb-10">
      <Stack.Screen options={{ title, headerShown: true }} />
      <Text className="text-2xl font-extrabold text-navy">{title}</Text>
      {(isPrivacy ? PRIVACY : TERMS).map((section) => (
        <View key={section.title} className="gap-1.5">
          <Text className="text-base font-bold text-navy">{section.title}</Text>
          <Text className="text-base leading-6 text-ink">{section.body}</Text>
        </View>
      ))}
    </ScrollView>
  );
}
