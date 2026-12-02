import { useCallback, useRef, useState } from 'react';

import type { SwipeAction } from '@/lib/swipe';
import { ApiError, api } from '@/services/api';

const MAX_ATTEMPTS = 4;
const BACKOFF_MS = [800, 2000, 5000];

const wait = (ms: number) => new Promise((resolve) => setTimeout(resolve, ms));

/**
 * Envoie les swipes en arrière-plan (« optimistic UI » : l'interface n'attend jamais le réseau).
 * Un échec réseau est retenté avec un délai croissant ; une erreur définitive (4xx) n'est pas retentée.
 */
export function useSwipeSender() {
  const [failedCount, setFailedCount] = useState(0);
  /** Dernier envoi en cours : le rewind l'attend avant d'appeler l'API pour ne pas la devancer. */
  const lastSend = useRef<Promise<unknown>>(Promise.resolve());

  /** Résout à `true` quand le swipe est enregistré côté serveur, `false` après abandon. */
  const send = useCallback((itemId: string, action: SwipeAction): Promise<boolean> => {
    const run = async (): Promise<boolean> => {
      for (let attempt = 0; attempt < MAX_ATTEMPTS; attempt++) {
        try {
          await api('/swipes', { method: 'POST', body: { item_id: itemId, action } });
          return true;
        } catch (error) {
          const retryable = !(error instanceof ApiError) || error.status === 0 || error.status >= 500;
          if (!retryable || attempt === MAX_ATTEMPTS - 1) {
            setFailedCount((n) => n + 1);
            return false;
          }
          await wait(BACKOFF_MS[attempt] ?? 5000);
        }
      }
      return false;
    };

    // Les envois partent dans l'ordre : le dernier swipe d'un article l'emporte côté serveur
    const result = lastSend.current.then(run);
    lastSend.current = result;
    return result;
  }, []);

  const flush = useCallback(() => lastSend.current, []);
  const dismissError = useCallback(() => setFailedCount(0), []);

  return { send, flush, failedCount, dismissError };
}
