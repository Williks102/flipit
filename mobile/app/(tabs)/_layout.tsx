import { Ionicons } from '@expo/vector-icons';
import { Tabs } from 'expo-router';

import { colors } from '@/lib/theme';

type IconName = keyof typeof Ionicons.glyphMap;

/** Une icône pleine quand l'onglet est actif, en contour sinon. */
const tabIcon = (active: IconName, inactive: IconName) =>
  function TabIcon({ color, size, focused }: { color: string | unknown; size: number; focused: boolean }) {
    return <Ionicons name={focused ? active : inactive} color={color as string} size={size} />;
  };

export default function TabsLayout() {
  return (
    <Tabs
      screenOptions={{
        headerShown: false,
        tabBarActiveTintColor: colors.brand,
        tabBarInactiveTintColor: colors.muted,
        tabBarLabelStyle: { fontSize: 11, fontWeight: '600' },
        tabBarStyle: { borderTopColor: colors.line },
      }}>
      <Tabs.Screen name="explore" options={{ title: 'Explore', tabBarIcon: tabIcon('compass', 'compass-outline') }} />
      <Tabs.Screen name="feed" options={{ title: 'Swipe', tabBarIcon: tabIcon('layers', 'layers-outline') }} />
      <Tabs.Screen name="favorites" options={{ title: 'Favoris', tabBarIcon: tabIcon('heart', 'heart-outline') }} />
      <Tabs.Screen name="messages" options={{ title: 'Messages', tabBarIcon: tabIcon('chatbubbles', 'chatbubbles-outline') }} />
      <Tabs.Screen name="profile" options={{ title: 'Profil', tabBarIcon: tabIcon('person', 'person-outline') }} />
    </Tabs>
  );
}
