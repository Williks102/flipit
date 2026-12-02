import * as Haptics from 'expo-haptics';
import { forwardRef, useImperativeHandle, useLayoutEffect, useRef, useState } from 'react';
import { View, type LayoutChangeEvent } from 'react-native';
import { GestureDetector, useExclusiveGestures, usePanGesture, useTapGesture } from 'react-native-gesture-handler';
import Animated, {
  Extrapolation,
  interpolate,
  useAnimatedStyle,
  useSharedValue,
  withSpring,
  withTiming,
  type SharedValue,
} from 'react-native-reanimated';
import { scheduleOnRN } from 'react-native-worklets';

import type { Item } from '@/lib/types';
import { decideSwipe, flyTarget, type SwipeAction } from '@/lib/swipe';
import { INFO_BUTTON, SwipeCard } from './SwipeCard';

export interface SwipeDeckHandle {
  /** Fait partir la carte du dessus (utilisé par les boutons). */
  swipe: (action: SwipeAction) => void;
}

interface SwipeDeckProps {
  items: Item[];
  onSwipe: (item: Item, action: SwipeAction) => void;
  onOpen: (item: Item) => void;
}

/** Cartes visibles : la carte du dessus et deux cartes derrière. */
const VISIBLE_CARDS = 3;
const FLY_DURATION_MS = 220;

export const SwipeDeck = forwardRef<SwipeDeckHandle, SwipeDeckProps>(function SwipeDeck({ items, onSwipe, onOpen }, ref) {
  const [area, setArea] = useState<{ width: number; height: number } | null>(null);
  /** 0 = carte du dessus au repos, 1 = carte partie : les cartes du dessous « montent » en proportion. */
  const progress = useSharedValue(0);
  const topHandle = useRef<TopCardHandle | null>(null);

  useImperativeHandle(ref, () => ({ swipe: (action) => topHandle.current?.swipe(action) }), []);

  const topId = items[0]?.id;
  useLayoutEffect(() => {
    progress.value = 0;
  }, [topId, progress]);

  const onLayout = (event: LayoutChangeEvent) => {
    const { width, height } = event.nativeEvent.layout;
    setArea({ width, height });
  };

  // Carte plein cadre : elle occupe toute la zone, avec une fine marge
  const cardWidth = area ? area.width - 12 : 0;
  const cardHeight = area ? area.height - 6 : 0;
  const visible = items.slice(0, VISIBLE_CARDS);

  return (
    <View className="flex-1 items-center justify-center" onLayout={onLayout}>
      {area
        ? [...visible].reverse().map((item) => {
            const index = visible.indexOf(item);
            return index === 0 ? (
              <TopCard
                key={item.id}
                ref={topHandle}
                item={item}
                width={cardWidth}
                height={cardHeight}
                progress={progress}
                onSwipe={onSwipe}
                onOpen={onOpen}
              />
            ) : (
              <BehindCard key={item.id} item={item} index={index} width={cardWidth} height={cardHeight} progress={progress} />
            );
          })
        : null}
    </View>
  );
});

function BehindCard({
  item,
  index,
  width,
  height,
  progress,
}: {
  item: Item;
  index: number;
  width: number;
  height: number;
  progress: SharedValue<number>;
}) {
  const style = useAnimatedStyle(() => ({
    transform: [
      { scale: interpolate(progress.value, [0, 1], [1 - 0.04 * index, 1 - 0.04 * (index - 1)], Extrapolation.CLAMP) },
    ],
  }));

  return (
    <Animated.View pointerEvents="none" style={[{ position: 'absolute', width, height }, style]}>
      <SwipeCard item={item} width={width} height={height} />
    </Animated.View>
  );
}

interface TopCardHandle {
  swipe: (action: SwipeAction) => void;
}

interface TopCardProps {
  item: Item;
  width: number;
  height: number;
  progress: SharedValue<number>;
  onSwipe: (item: Item, action: SwipeAction) => void;
  onOpen: (item: Item) => void;
}

const TopCard = forwardRef<TopCardHandle, TopCardProps>(function TopCard(
  { item, width, height, progress, onSwipe, onOpen },
  ref,
) {
  // Chaque carte a ses propres valeurs : une nouvelle carte démarre toujours au centre, sans saut
  const tx = useSharedValue(0);
  const ty = useSharedValue(0);
  const flying = useSharedValue(false);
  /** Photo affichée : toucher le bord gauche / droit de la carte fait défiler les photos (comme Tinder). */
  const [photoIndex, setPhotoIndex] = useState(0);

  /** Appelé sur le thread JS une fois la carte sortie de l'écran. */
  const commit = (action: SwipeAction) => {
    void Haptics.impactAsync(
      action === 'super_like' ? Haptics.ImpactFeedbackStyle.Medium : Haptics.ImpactFeedbackStyle.Light,
    ).catch(() => {});
    onSwipe(item, action);
  };

  /** Fait partir la carte. Marquée worklet : utilisable depuis le geste (thread UI) comme depuis un bouton. */
  const fly = (action: SwipeAction) => {
    'worklet';
    if (flying.value) return;
    flying.value = true;

    const target = flyTarget(action, width, height, ty.value);
    progress.value = withTiming(1, { duration: FLY_DURATION_MS });
    tx.value = withTiming(target.x, { duration: FLY_DURATION_MS });
    ty.value = withTiming(target.y, { duration: FLY_DURATION_MS }, (finished) => {
      if (finished) scheduleOnRN(commit, action);
    });
  };

  useImperativeHandle(ref, () => ({ swipe: (action) => fly(action) }));

  const pan = usePanGesture({
    minDistance: 8,
    onUpdate: (event) => {
      'worklet';
      if (flying.value) return;
      tx.value = event.translationX;
      ty.value = event.translationY;
      progress.value = Math.min(1, Math.hypot(event.translationX, event.translationY) / (width * 0.5));
    },
    onDeactivate: (event) => {
      'worklet';
      if (flying.value) return;
      const action = event.canceled
        ? null
        : decideSwipe(tx.value, ty.value, event.velocityX, event.velocityY, width);

      if (action) {
        fly(action);
      } else {
        tx.value = withSpring(0, { damping: 18, stiffness: 220 });
        ty.value = withSpring(0, { damping: 18, stiffness: 220 });
        progress.value = withSpring(0);
      }
    },
  });

  // Un simple tap (sans déplacement) : bords = photo précédente / suivante, centre ou flèche = fiche détaillée.
  // Le glissement garde la priorité.
  const photoCount = item.images.length;
  const tap = useTapGesture({
    runOnJS: true,
    maxDeltaX: 10,
    maxDeltaY: 10,
    onActivate: (event) => {
      const onInfoArrow =
        event.x >= width - INFO_BUTTON.right - INFO_BUTTON.size - 12 &&
        event.y >= height - INFO_BUTTON.bottom - INFO_BUTTON.size - 12 &&
        event.y <= height - INFO_BUTTON.bottom + 12;
      if (photoCount > 1 && !onInfoArrow && event.y < height - 150) {
        if (event.x < width * 0.3) {
          setPhotoIndex((index) => Math.max(0, index - 1));
          return;
        }
        if (event.x > width * 0.7) {
          setPhotoIndex((index) => Math.min(photoCount - 1, index + 1));
          return;
        }
      }
      onOpen(item);
    },
  });
  const gesture = useExclusiveGestures(pan, tap);

  const style = useAnimatedStyle(() => ({
    transform: [
      { translateX: tx.value },
      { translateY: ty.value },
      { rotate: `${interpolate(tx.value, [-width, 0, width], [-14, 0, 14], Extrapolation.CLAMP)}deg` },
    ],
  }));

  return (
    <GestureDetector gesture={gesture}>
      <Animated.View style={[{ position: 'absolute', width, height }, style]}>
        <SwipeCard item={item} width={width} height={height} photoIndex={photoIndex} tx={tx} ty={ty} />
      </Animated.View>
    </GestureDetector>
  );
});
