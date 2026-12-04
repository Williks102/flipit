import { useQueryClient } from '@tanstack/react-query';
import { useRouter } from 'expo-router';
import { useEffect } from 'react';

import { loadNotifications, registerForPush, sendToken } from '@/services/push';
import { CONVERSATIONS_KEY } from './useConversations';
import { UNREAD_KEY } from './useUnreadCount';

/**
 * Active les notifications push pour l'utilisateur connecté :
 * enregistrement du jeton, affichage au premier plan, ouverture de la conversation au toucher.
 */
export function usePushNotifications(enabled: boolean) {
  const router = useRouter();
  const queryClient = useQueryClient();

  useEffect(() => {
    const Notifications = loadNotifications();
    if (!enabled || !Notifications) return;

    // Application ouverte : on affiche quand même la bannière
    Notifications.setNotificationHandler({
      handleNotification: async () => ({ shouldShowBanner: true, shouldShowList: true, shouldPlaySound: true, shouldSetBadge: false }),
    });

    void registerForPush();

    const openConversation = (data: unknown) => {
      const payload = data as { conversation_id?: unknown; screen?: unknown } | null;
      if (payload?.screen === 'wallet') return router.push('/wallet');
      if (payload?.screen === 'admin_reports') return router.push('/admin/reports');
      if (payload?.screen === 'admin_verifications') return router.push('/admin/verifications');
      if (payload?.screen === 'admin_withdrawals') return router.navigate('/payouts');
      if (payload?.screen === 'admin_payments') return router.navigate({ pathname: '/refunds', params: { filter: 'payment_issue' } });
      if (payload?.screen === 'admin_cancellations') return router.navigate({ pathname: '/refunds', params: { filter: 'cancellation' } });
      const id = payload?.conversation_id;
      if (typeof id === 'string' && id) router.push({ pathname: '/chat/[id]', params: { id } });
    };

    const received = Notifications.addNotificationReceivedListener(() => {
      // Mise à jour immédiate de la pastille et de la liste, sans attendre l'interrogation périodique
      void queryClient.invalidateQueries({ queryKey: UNREAD_KEY });
      void queryClient.invalidateQueries({ queryKey: CONVERSATIONS_KEY });
    });
    const tapped = Notifications.addNotificationResponseReceivedListener((response) => {
      openConversation(response.notification.request.content.data);
    });
    // Jeton renouvelé par Firebase
    const refreshed = Notifications.addPushTokenListener((token) => {
      if (typeof token.data === 'string') void sendToken(token.data).catch(() => undefined);
    });

    // Application lancée en touchant une notification
    const last = Notifications.getLastNotificationResponse();
    if (last) openConversation(last.notification.request.content.data);

    return () => {
      received.remove();
      tapped.remove();
      refreshed.remove();
    };
  }, [enabled, router, queryClient]);
}
