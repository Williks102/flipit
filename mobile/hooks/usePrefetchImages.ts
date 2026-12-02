import { Image } from 'expo-image';
import { useEffect, useRef } from 'react';

import type { Item } from '@/lib/types';
import { PREFETCH_AHEAD } from '@/lib/swipe';

/**
 * Précharge les vignettes des cartes N+1, N+2 et N+3 (CLAUDE.md §3.2) pour qu'elles soient
 * déjà en cache quand elles arrivent au sommet du deck.
 */
export function usePrefetchImages(deck: Item[]) {
  const prefetched = useRef(new Set<string>());

  useEffect(() => {
    const upcoming = deck.slice(1, 1 + PREFETCH_AHEAD);
    // 1re photo des cartes suivantes + autres photos de la carte du dessus (pour les faire défiler sans attente)
    const urls = [...upcoming.map((item) => item.images[0]), ...(deck[0]?.images.slice(1) ?? [])]
      .map((image) => image?.thumb_url)
      .filter((url): url is string => !!url && !prefetched.current.has(url));

    if (urls.length === 0) return;
    urls.forEach((url) => prefetched.current.add(url));
    void Image.prefetch(urls, 'memory-disk').catch(() => {
      // échec réseau : on retentera quand la carte sera affichée
      urls.forEach((url) => prefetched.current.delete(url));
    });
  }, [deck]);
}
