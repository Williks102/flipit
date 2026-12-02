export type SwipeAction = 'like' | 'pass' | 'super_like';

/** Taille d'un lot et seuil de rechargement (CLAUDE.md §3.2). */
export const FEED_BATCH_SIZE = 15;
export const FEED_REFILL_THRESHOLD = 5;
/** Nombre de cartes suivantes dont on précharge l'image (N+1, N+2, N+3). */
export const PREFETCH_AHEAD = 3;
/** Fenêtre pendant laquelle un « Passer » peut être annulé (identique à l'API). */
export const REWIND_WINDOW_MS = 5 * 60 * 1000;

/** Vitesse (px/s) à partir de laquelle un geste rapide valide un swipe même court. */
const FLING_VELOCITY = 900;
const SUPER_FLING_VELOCITY = 1100;

/**
 * Décide de l'action d'un swipe au relâchement, ou null si la carte doit revenir au centre.
 * Fonction pure marquée « worklet » : elle s'exécute sur le thread UI pendant le geste.
 */
export function decideSwipe(
  translationX: number,
  translationY: number,
  velocityX: number,
  velocityY: number,
  cardWidth: number,
): SwipeAction | null {
  'worklet';
  const thresholdX = cardWidth * 0.3;
  const thresholdUp = cardWidth * 0.3;

  const mostlyVertical = Math.abs(translationY) > Math.abs(translationX) * 1.2;
  const flingsUp = velocityY < -SUPER_FLING_VELOCITY && Math.abs(velocityY) > Math.abs(velocityX);

  // Vers le haut : Super Like
  if ((translationY < -thresholdUp && mostlyVertical) || (flingsUp && translationY < 0)) {
    return 'super_like';
  }
  if (translationX > thresholdX || (velocityX > FLING_VELOCITY && translationX > 0)) return 'like';
  if (translationX < -thresholdX || (velocityX < -FLING_VELOCITY && translationX < 0)) return 'pass';
  return null;
}

/** Destination (hors écran) de la carte selon l'action, en pixels. */
export function flyTarget(action: SwipeAction, width: number, height: number, currentY: number) {
  'worklet';
  if (action === 'super_like') return { x: 0, y: -height * 1.3 };
  return { x: action === 'like' ? width * 1.6 : -width * 1.6, y: currentY };
}
