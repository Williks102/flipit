import '../global.css';

import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { Stack } from 'expo-router';
import { StatusBar } from 'expo-status-bar';
import { GestureHandlerRootView } from 'react-native-gesture-handler';

import { ErrorState } from '@/components/ui/ErrorState';
import { LoadingView } from '@/components/ui/LoadingView';
import { AuthProvider, useAuth } from '@/hooks/useAuth';
import { usePushNotifications } from '@/hooks/usePushNotifications';
import { ToastProvider } from '@/hooks/useToast';
import { colors } from '@/lib/theme';

const queryClient = new QueryClient({
  defaultOptions: {
    queries: { retry: 1, staleTime: 30_000, refetchOnWindowFocus: false },
  },
});

function RootNavigator() {
  const { status, errorMessage, retry } = useAuth();
  usePushNotifications(status === 'signedIn');

  if (status === 'loading') return <LoadingView />;

  if (status === 'error') {
    return <ErrorState message={errorMessage ?? 'Connexion impossible.'} onRetry={retry} />;
  }

  return (
    <Stack screenOptions={{ headerShown: false }}>
      <Stack.Protected guard={status === 'signedIn'}>
        <Stack.Screen name="(tabs)" />
        <Stack.Screen
          name="item/[id]"
          options={{ headerShown: true, title: '', headerBackTitle: 'Retour', headerTintColor: colors.navy }}
        />
        <Stack.Screen
          name="chat/[id]"
          options={{ headerShown: true, title: '', headerBackTitle: 'Retour', headerTintColor: colors.navy }}
        />
        <Stack.Screen
          name="sell"
          options={{ headerShown: true, title: 'Vendre un article', presentation: 'modal', headerBackTitle: 'Annuler', headerTintColor: colors.navy }}
        />
        <Stack.Screen
          name="checkout/[itemId]"
          options={{ headerShown: true, title: 'Paiement', headerBackTitle: 'Retour', headerTintColor: colors.navy }}
        />
        <Stack.Screen
          name="orders/index"
          options={{ headerShown: true, title: 'Mes commandes', headerBackTitle: 'Retour', headerTintColor: colors.navy }}
        />
        <Stack.Screen
          name="orders/[id]"
          options={{ headerShown: true, title: 'Commande', headerBackTitle: 'Retour', headerTintColor: colors.navy }}
        />
        <Stack.Screen name="admin" options={{ headerShown: false }} />
        <Stack.Screen
          name="wallet"
          options={{ headerShown: true, title: 'Mon portefeuille', headerBackTitle: 'Retour', headerTintColor: colors.navy }}
        />
        <Stack.Screen
          name="edit-item/[id]"
          options={{ headerShown: true, title: 'Modifier l’article', headerBackTitle: 'Retour', headerTintColor: colors.navy }}
        />
        <Stack.Screen
          name="my-items"
          options={{ headerShown: true, title: 'Mes articles', headerBackTitle: 'Retour', headerTintColor: colors.navy }}
        />
        <Stack.Screen
          name="users/[id]"
          options={{ headerShown: true, title: 'Profil', headerBackTitle: 'Retour', headerTintColor: colors.navy }}
        />
        <Stack.Screen
          name="verification"
          options={{ headerShown: true, title: 'Vendeur vérifié', headerBackTitle: 'Retour', headerTintColor: colors.navy }}
        />
      </Stack.Protected>
      {/* Lisibles connecté ou non (inscription, profil) */}
      <Stack.Screen name="legal/[doc]" options={{ headerShown: true, headerBackTitle: 'Retour', headerTintColor: colors.navy }} />
      <Stack.Protected guard={status === 'signedOut'}>
        <Stack.Screen name="(auth)" />
      </Stack.Protected>
    </Stack>
  );
}

export default function RootLayout() {
  return (
    <GestureHandlerRootView style={{ flex: 1 }}>
      <QueryClientProvider client={queryClient}>
        <AuthProvider>
          <ToastProvider>
            <StatusBar style="dark" />
            <RootNavigator />
          </ToastProvider>
        </AuthProvider>
      </QueryClientProvider>
    </GestureHandlerRootView>
  );
}
