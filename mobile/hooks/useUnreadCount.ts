import { useQuery } from '@tanstack/react-query';

import { chatService } from '@/services/chat';

export const UNREAD_KEY = ['unread'] as const;

/**
 * Nombre de messages non lus, pour la pastille de l'onglet Messages. Actualisé toutes les 15 secondes
 * (filet de sécurité : les notifications push mettent aussi la pastille à jour) et à chaque retour sur l'application.
 */
export function useUnreadCount() {
  return useQuery({
    queryKey: UNREAD_KEY,
    queryFn: () => chatService.unread(),
    refetchInterval: 15_000,
    refetchOnMount: 'always',
    // Une erreur réseau ne doit pas faire disparaître la pastille : on garde la dernière valeur connue
    retry: false,
  });
}
