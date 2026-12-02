import { useFocusEffect } from 'expo-router';
import { useCallback, useEffect, useRef, useState } from 'react';
import { AppState } from 'react-native';

import type { ChatMessage } from '@/lib/types';
import { ApiError } from '@/services/api';
import { chatService, type OutgoingMessage } from '@/services/chat';

const POLL_INTERVAL_MS = 4000;

type Status = 'loading' | 'ready' | 'error';

/** Fusionne par identifiant (un message déjà connu est mis à jour : statut d'une offre) et trie par date. */
function merge(current: ChatMessage[], incoming: ChatMessage[]): ChatMessage[] {
  const byId = new Map(current.map((m) => [m.id, m]));
  incoming.forEach((m) => byId.set(m.id, m));
  return [...byId.values()].sort((a, b) => a.created_at.localeCompare(b.created_at) || a.id.localeCompare(b.id));
}

/**
 * Messages d'une conversation. Le serveur n'a pas de temps réel : on interroge l'API toutes les
 * 4 secondes tant que l'écran est affiché et l'application au premier plan (« polling »).
 * Chaque requête renvoie les derniers messages, ce qui met aussi à jour le statut des offres.
 */
export function useChatMessages(conversationId: string | undefined, onChange?: () => void) {
  const [messages, setMessages] = useState<ChatMessage[]>([]);
  const [status, setStatus] = useState<Status>('loading');
  const [errorMessage, setErrorMessage] = useState<string | null>(null);
  const timer = useRef<ReturnType<typeof setInterval> | null>(null);
  const known = useRef<ChatMessage[]>([]);
  const onChangeRef = useRef(onChange);
  onChangeRef.current = onChange;

  const apply = useCallback((incoming: ChatMessage[]) => {
    const next = merge(known.current, incoming);
    const changed = next.length !== known.current.length || next.some((m, i) => m !== known.current[i] && JSON.stringify(m) !== JSON.stringify(known.current[i]));
    if (changed) {
      known.current = next;
      setMessages(next);
      onChangeRef.current?.();
    }
  }, []);

  const refresh = useCallback(async () => {
    if (!conversationId) return;
    try {
      apply(await chatService.messages(conversationId));
      setStatus('ready');
      setErrorMessage(null);
    } catch (error) {
      // Un échec de polling ne doit pas effacer la conversation déjà affichée
      if (known.current.length === 0) {
        setStatus('error');
        setErrorMessage(error instanceof ApiError ? error.message : 'Impossible de charger la conversation.');
      }
    }
  }, [apply, conversationId]);

  useEffect(() => {
    known.current = [];
    setMessages([]);
    setStatus('loading');
  }, [conversationId]);

  // Polling : uniquement quand l'écran est au premier plan ET que l'application est active
  useFocusEffect(
    useCallback(() => {
      void refresh();
      const start = () => {
        if (timer.current) clearInterval(timer.current);
        timer.current = setInterval(() => void refresh(), POLL_INTERVAL_MS);
      };
      const stop = () => {
        if (timer.current) clearInterval(timer.current);
        timer.current = null;
      };
      start();
      const subscription = AppState.addEventListener('change', (state) => {
        if (state === 'active') {
          void refresh();
          start();
        } else {
          stop();
        }
      });
      return () => {
        stop();
        subscription.remove();
      };
    }, [refresh]),
  );

  const send = useCallback(
    async (message: OutgoingMessage) => {
      if (!conversationId) return;
      const created = await chatService.send(conversationId, message);
      apply([created]);
    },
    [apply, conversationId],
  );

  const respondToOffer = useCallback(
    async (messageId: string, answer: 'accepted' | 'rejected') => {
      const updated = await chatService.respondToOffer(messageId, answer);
      apply([updated]);
      await refresh(); // récupère aussi le message système créé par le serveur
    },
    [apply, refresh],
  );

  return { messages, status, errorMessage, send, respondToOffer, retry: refresh };
}
