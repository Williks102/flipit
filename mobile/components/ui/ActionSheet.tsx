import { Ionicons } from '@expo/vector-icons';
import { Modal, Platform, Pressable, Text, View } from 'react-native';

import { colors } from '@/lib/theme';

export interface SheetAction {
  label: string;
  icon: keyof typeof Ionicons.glyphMap;
  onPress: () => void;
}

/** Feuille de choix qui monte du bas de l'écran (ex. « Prendre une photo » / « Choisir dans la galerie »). */
export function ActionSheet({ visible, title, actions, onClose }: { visible: boolean; title: string; actions: SheetAction[]; onClose: () => void }) {
  return (
    <Modal visible={visible} transparent animationType="slide" onRequestClose={onClose}>
      <View className="flex-1 justify-end">
        <Pressable accessibilityLabel="Fermer" className="absolute inset-0 bg-black/40" onPress={onClose} />
        <View className="gap-1 rounded-t-3xl bg-white p-4 pb-8">
          <Text className="px-2 pb-2 text-lg font-bold text-navy">{title}</Text>
          {actions.map((action) => (
            <Pressable
              key={action.label}
              accessibilityRole="button"
              onPress={() => {
                onClose();
                // Sur téléphone, on laisse la feuille finir de se fermer avant d'ouvrir l'appareil photo ou la
                // galerie ; sur le web, il faut rester dans le geste de l'utilisateur (sélecteur de fichiers).
                if (Platform.OS === 'web') action.onPress();
                else setTimeout(action.onPress, 350);
              }}
              className="flex-row items-center gap-3 rounded-xl px-2 py-3.5 active:bg-surface">
              <Ionicons name={action.icon} size={24} color={colors.navy} />
              <Text className="text-base font-medium text-ink">{action.label}</Text>
            </Pressable>
          ))}
          <Pressable accessibilityRole="button" onPress={onClose} className="mt-1 items-center rounded-xl py-3.5 active:bg-surface">
            <Text className="text-base font-semibold text-brand">Annuler</Text>
          </Pressable>
        </View>
      </View>
    </Modal>
  );
}
