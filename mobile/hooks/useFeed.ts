import { useCallback, useEffect, useRef, useState } from 'react';

import type { FeedFilters, FeedResponse, Item } from '@/lib/types';
import {
  FEED_BATCH_SIZE,
  FEED_REFILL_THRESHOLD,
  REWIND_WINDOW_MS,
  type SwipeAction,
} from '@/lib/swipe';
import { ApiError, api } from '@/services/api';
import { useSwipeSender } from './useSwipeSender';

type Status = 'loading' | 'ready' | 'error';

interface PassRecord {
  item: Item;
  at: number;
}

/**
 * Gère le deck local :
 * - charge un lot de 15 articles, puis en recharge un dès qu'il reste 5 cartes (CLAUDE.md §3.2) ;
 * - envoie `exclude[]` (cartes déjà dans le deck) pour ne jamais recevoir de doublons ;
 * - retire la carte tout de suite au swipe et envoie `POST /swipes` en arrière-plan ;
 * - permet d'annuler le dernier « Passer » (rewind).
 */
export function useFeed(filters: FeedFilters, options: { onSwipeSaved?: (action: SwipeAction) => void } = {}) {
  const [deck, setDeck] = useState<Item[]>([]);
  const [status, setStatus] = useState<Status>('loading');
  const [errorMessage, setErrorMessage] = useState<string | null>(null);
  const [exhausted, setExhausted] = useState(false);
  const [lastPass, setLastPass] = useState<PassRecord | null>(null);
  const [notice, setNotice] = useState<string | null>(null);

  const { send, flush, failedCount, dismissError } = useSwipeSender();

  const deckRef = useRef<Item[]>([]);
  const fetching = useRef(false);
  /** Incrémenté à chaque changement de filtres : ignore les réponses d'un ancien chargement. */
  const generation = useRef(0);
  const passes = useRef<PassRecord[]>([]);
  const onSwipeSaved = useRef(options.onSwipeSaved);
  onSwipeSaved.current = options.onSwipeSaved;

  const filtersKey = `${filters.collection_slug ?? ''}|${filters.category_slug ?? ''}`;

  const setDeckSynced = useCallback((updater: (current: Item[]) => Item[]) => {
    const next = updater(deckRef.current);
    deckRef.current = next;
    setDeck(next);
  }, []);

  const loadBatch = useCallback(
    async (reset: boolean) => {
      if (fetching.current) return;
      fetching.current = true;
      const myGeneration = generation.current;

      try {
        const response = await api<FeedResponse>('/feed', {
          query: {
            collection_slug: filters.collection_slug,
            category_slug: filters.category_slug,
            limit: FEED_BATCH_SIZE,
            exclude: reset ? undefined : deckRef.current.map((item) => item.id),
          },
        });
        if (myGeneration !== generation.current) return;

        const known = new Set(reset ? [] : deckRef.current.map((item) => item.id));
        const fresh = response.data.filter((item) => !known.has(item.id));

        setDeckSynced((current) => (reset ? fresh : [...current, ...fresh]));
        // Plus rien de nouveau à charger : on arrête de rappeler l'API
        setExhausted(response.is_exhausted || fresh.length === 0);
        setStatus('ready');
        setErrorMessage(null);
      } catch (error) {
        if (myGeneration !== generation.current) return;
        const message = error instanceof ApiError ? error.message : 'Impossible de charger les articles.';
        if (reset || deckRef.current.length === 0) {
          setStatus('error');
          setErrorMessage(message);
        }
        // Rechargement en arrière-plan raté : le deck actuel reste jouable, on retentera au prochain swipe
      } finally {
        fetching.current = false;
      }
    },
    // eslint-disable-next-line react-hooks/exhaustive-deps
    [filtersKey, setDeckSynced],
  );

  // Changement de filtres (ou premier affichage) : on repart d'un deck vide
  useEffect(() => {
    generation.current += 1;
    fetching.current = false;
    deckRef.current = [];
    passes.current = [];
    setDeck([]);
    setExhausted(false);
    setLastPass(null);
    setStatus('loading');
    void loadBatch(true);
  }, [filtersKey, loadBatch]);

  // Plus que 5 cartes (ou moins) : on précharge le lot suivant
  useEffect(() => {
    if (status === 'ready' && !exhausted && !fetching.current && deck.length <= FEED_REFILL_THRESHOLD) {
      void loadBatch(false);
    }
  }, [deck.length, status, exhausted, loadBatch]);

  const swipe = useCallback(
    (item: Item, action: SwipeAction) => {
      setDeckSynced((current) => current.filter((card) => card.id !== item.id));

      if (action === 'pass') {
        const record = { item, at: Date.now() };
        passes.current = [...passes.current, record].slice(-20);
        setLastPass(record);
      }
      // Enregistré côté serveur : l'appelant peut actualiser favoris et compteurs
      void send(item.id, action).then((saved) => {
        if (saved) onSwipeSaved.current?.(action);
      });
    },
    [send, setDeckSynced],
  );

  const canRewind = !!lastPass && Date.now() - lastPass.at < REWIND_WINDOW_MS;

  const rewind = useCallback(async () => {
    const record = passes.current[passes.current.length - 1];
    if (!record || Date.now() - record.at >= REWIND_WINDOW_MS) {
      setNotice('Plus de swipe à annuler.');
      return;
    }

    // La carte revient tout de suite (optimiste) ; l'API est appelée une fois le swipe enregistré
    passes.current = passes.current.slice(0, -1);
    setLastPass(passes.current[passes.current.length - 1] ?? null);
    setDeckSynced((current) => [record.item, ...current.filter((card) => card.id !== record.item.id)]);

    try {
      await flush();
      await api('/swipes/last', { method: 'DELETE' });
    } catch (error) {
      if (error instanceof ApiError && error.status === 404) {
        // Le serveur n'a plus ce « Passer » (délai dépassé) : on retire la carte rendue
        setDeckSynced((current) => current.filter((card) => card.id !== record.item.id));
        setNotice('Impossible d’annuler : le délai de 5 minutes est dépassé.');
      }
    }
  }, [flush, setDeckSynced]);

  const retry = useCallback(() => {
    generation.current += 1;
    fetching.current = false;
    setStatus('loading');
    setExhausted(false);
    void loadBatch(true);
  }, [loadBatch]);

  return {
    deck,
    status,
    errorMessage,
    exhausted,
    canRewind,
    notice,
    syncFailed: failedCount > 0,
    swipe,
    rewind,
    retry,
    dismissNotice: () => setNotice(null),
    dismissSyncError: dismissError,
  };
}
