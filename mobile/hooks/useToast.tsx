import { Ionicons } from '@expo/vector-icons';
import { createContext, useCallback, useContext, useEffect, useMemo, useRef, useState, type ReactNode } from 'react';
import { Pressable, Text } from 'react-native';
import Animated, { FadeInUp, FadeOutUp } from 'react-native-reanimated';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

import { colors } from '@/lib/theme';

interface ToastOptions {
  message: string;
  icon?: keyof typeof Ionicons.glyphMap;
  iconColor?: string;
  actionLabel?: string;
  onAction?: () => void;
  /** Durée d'affichage en ms (3 s par défaut). */
  duration?: number;
}

interface ToastContextValue {
  show: (options: ToastOptions) => void;
}

const ToastContext = createContext<ToastContextValue | null>(null);

/** Sous l'en-tête des écrans : le message ne recouvre ni la barre d'onglets ni les boutons d'action du deck. */
const TOP_OFFSET = 64;

/**
 * Message de confirmation éphémère (« Ajouté à vos favoris »…), affiché en haut de l'écran. Un seul message à la fois,
 * le nouveau remplace l'ancien. Ne bloque jamais l'interface.
 */
export function ToastProvider({ children }: { children: ReactNode }) {
  const [toast, setToast] = useState<(ToastOptions & { id: number }) | null>(null);
  const timer = useRef<ReturnType<typeof setTimeout> | null>(null);
  const insets = useSafeAreaInsets();

  const dismiss = useCallback(() => {
    if (timer.current) clearTimeout(timer.current);
    setToast(null);
  }, []);

  const show = useCallback((options: ToastOptions) => {
    if (timer.current) clearTimeout(timer.current);
    setToast({ ...options, id: Date.now() });
    timer.current = setTimeout(() => setToast(null), options.duration ?? 3000);
  }, []);

  useEffect(() => () => {
    if (timer.current) clearTimeout(timer.current);
  }, []);

  const value = useMemo(() => ({ show }), [show]);

  return (
    <ToastContext.Provider value={value}>
      {children}
      {toast ? (
        <Animated.View
          key={toast.id}
          entering={FadeInUp.duration(180)}
          exiting={FadeOutUp.duration(150)}
          pointerEvents="box-none"
          style={{ position: 'absolute', left: 16, right: 16, top: insets.top + TOP_OFFSET, zIndex: 50 }}>
          <Pressable
            onPress={dismiss}
            accessibilityRole="alert"
            className="flex-row items-center gap-3 rounded-2xl bg-navy px-4 py-3 shadow-lg">
            {toast.icon ? <Ionicons name={toast.icon} size={20} color={toast.iconColor ?? colors.white} /> : null}
            <Text className="flex-1 text-sm font-medium text-white">{toast.message}</Text>
            {toast.actionLabel && toast.onAction ? (
              <Pressable
                accessibilityRole="button"
                hitSlop={8}
                onPress={() => {
                  dismiss();
                  toast.onAction?.();
                }}>
                <Text className="text-sm font-bold text-brand">{toast.actionLabel}</Text>
              </Pressable>
            ) : null}
          </Pressable>
        </Animated.View>
      ) : null}
    </ToastContext.Provider>
  );
}

export function useToast(): ToastContextValue {
  const context = useContext(ToastContext);
  if (!context) throw new Error('useToast doit être utilisé dans <ToastProvider>.');
  return context;
}
