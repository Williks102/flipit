import { Redirect } from 'expo-router';

import { useAuth } from '@/hooks/useAuth';

/** Les administrateurs arrivent sur leur tableau de bord, les autres sur le deck de swipe. */
export default function TabsIndex() {
  const { user } = useAuth();

  return <Redirect href={user?.is_admin ? '/dashboard' : '/feed'} />;
}
