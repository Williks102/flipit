import { useQuery } from '@tanstack/react-query';

import { chatService } from '@/services/chat';

export const CONVERSATIONS_KEY = ['conversations'] as const;

/** Liste des conversations, actualisée toutes les 15 secondes tant que l'écran est affiché. */
export function useConversations() {
  return useQuery({
    queryKey: CONVERSATIONS_KEY,
    queryFn: () => chatService.list(),
    refetchInterval: 15_000,
  });
}

export function useConversation(id: string | undefined) {
  return useQuery({
    queryKey: ['conversation', id],
    queryFn: () => chatService.get(id as string),
    enabled: !!id,
  });
}
