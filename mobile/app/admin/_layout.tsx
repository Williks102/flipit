import { Redirect, Stack } from 'expo-router';

import { useAuth } from '@/hooks/useAuth';
import { colors } from '@/lib/theme';

/**
 * Zone réservée aux administrateurs. Cette garde n'est qu'un confort d'affichage : c'est le serveur qui
 * refuse (403) toute requête /api/admin/* d'un compte qui n'est pas administrateur.
 */
export default function AdminLayout() {
  const { user } = useAuth();

  if (!user?.is_admin) return <Redirect href="/profile" />;

  return <Stack screenOptions={{ headerShown: true, headerBackTitle: 'Retour', headerTintColor: colors.navy }} />;
}
