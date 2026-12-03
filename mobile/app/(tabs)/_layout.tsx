import { Ionicons } from '@expo/vector-icons';
import { Tabs } from 'expo-router';

import { useAdminStats } from '@/hooks/useAdmin';
import { useAuth } from '@/hooks/useAuth';
import { useUnreadCount } from '@/hooks/useUnreadCount';
import { formatBadgeCount } from '@/lib/format';
import { colors } from '@/lib/theme';

type IconName = keyof typeof Ionicons.glyphMap;

/** Une icône pleine quand l'onglet est actif, en contour sinon. */
const tabIcon = (active: IconName, inactive: IconName) =>
  function TabIcon({ color, size, focused }: { color: string | unknown; size: number; focused: boolean }) {
    return <Ionicons name={focused ? active : inactive} color={color as string} size={size} />;
  };

export default function TabsLayout() {
  const unread = useUnreadCount();
  const { user } = useAuth();
  const isAdmin = !!user?.is_admin;
  const stats = useAdminStats({ enabled: isAdmin });
  const attention = stats.data?.attention;
  // href: null masque l'onglet sans supprimer la route : un administrateur a sa barre dédiée, les autres la barre classique
  const userTab = isAdmin ? { href: null } : {};
  const adminTab = isAdmin ? {} : { href: null };

  return (
    <Tabs
      screenOptions={{
        headerShown: false,
        tabBarActiveTintColor: colors.brand,
        tabBarInactiveTintColor: colors.muted,
        tabBarLabelStyle: { fontSize: 11, fontWeight: '600' },
        tabBarStyle: { borderTopColor: colors.line },
        tabBarBadgeStyle: { backgroundColor: colors.brand, color: colors.white, fontSize: 11, fontWeight: '700' },
      }}>
      <Tabs.Screen name="dashboard" options={{ ...adminTab, headerShown: true, title: 'Tableau de bord', tabBarLabel: 'Tableau de bord', tabBarIcon: tabIcon('speedometer', 'speedometer-outline') }} />
      <Tabs.Screen
        name="disputes"
        options={{ ...adminTab, headerShown: true, title: 'Litiges', tabBarLabel: 'Litiges', tabBarIcon: tabIcon('flag', 'flag-outline'), tabBarBadge: formatBadgeCount(attention?.disputed_orders ?? 0) }}
      />
      <Tabs.Screen
        name="refunds"
        options={{
          ...adminTab,
          headerShown: true,
          title: 'Remboursements', tabBarLabel: 'Remboursements',
          tabBarIcon: tabIcon('return-up-back', 'return-up-back-outline'),
          tabBarBadge: formatBadgeCount((attention?.cancellation_requests ?? 0) + (attention?.failed_refunds ?? 0)),
        }}
      />
      <Tabs.Screen
        name="payouts"
        options={{ ...adminTab, headerShown: true, title: 'Retraits', tabBarLabel: 'Retraits', tabBarIcon: tabIcon('cash', 'cash-outline'), tabBarBadge: formatBadgeCount(attention?.pending_withdrawals ?? 0) }}
      />
      <Tabs.Screen name="feed" options={{ ...userTab, title: 'Swipe', tabBarIcon: tabIcon('layers', 'layers-outline') }} />
      <Tabs.Screen name="explore" options={{ ...userTab, title: 'Explore', tabBarIcon: tabIcon('compass', 'compass-outline') }} />
      <Tabs.Screen name="favorites" options={{ ...userTab, title: 'Favoris', tabBarIcon: tabIcon('heart', 'heart-outline') }} />
      <Tabs.Screen
        name="messages"
        options={{
          ...userTab,
          title: 'Messages',
          tabBarIcon: tabIcon('chatbubbles', 'chatbubbles-outline'),
          // Pastille : nombre de messages non lus, visible depuis n'importe quel onglet
          tabBarBadge: formatBadgeCount(unread.data?.messages ?? 0),
          tabBarAccessibilityLabel: unread.data?.messages ? `Messages, ${unread.data.messages} non lus` : 'Messages',
        }}
      />
      <Tabs.Screen name="profile" options={{ title: 'Profil', tabBarIcon: tabIcon('person', 'person-outline') }} />
    </Tabs>
  );
}
