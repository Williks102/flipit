import { Ionicons } from '@expo/vector-icons';
import { Image } from 'expo-image';
import * as ImagePicker from 'expo-image-picker';
import { useState } from 'react';
import { ActivityIndicator, Platform, Pressable, Text, View } from 'react-native';

import { ActionSheet } from '@/components/ui/ActionSheet';
import type { PhotoEntry, PickedAsset } from '@/hooks/usePhotoUploads';
import { useToast } from '@/hooks/useToast';
import { colors } from '@/lib/theme';

interface PhotoPickerProps {
  photos: PhotoEntry[];
  max: number;
  onAdd: (assets: PickedAsset[]) => void;
  onRemove: (id: string) => void;
  onRetry: (id: string) => void;
  onMakeCover: (id: string) => void;
  error?: string;
}

const toAssets = (result: ImagePicker.ImagePickerResult): PickedAsset[] =>
  result.canceled ? [] : result.assets.map((a) => ({ uri: a.uri, width: a.width, height: a.height }));

export function PhotoPicker({ photos, max, onAdd, onRemove, onRetry, onMakeCover, error }: PhotoPickerProps) {
  const toast = useToast();
  const [sheetOpen, setSheetOpen] = useState(false);

  async function fromGallery() {
    const result = await ImagePicker.launchImageLibraryAsync({
      mediaTypes: ['images'],
      allowsMultipleSelection: true,
      selectionLimit: max - photos.length,
      quality: 1,
    });
    onAdd(toAssets(result));
  }

  async function fromCamera() {
    const permission = await ImagePicker.requestCameraPermissionsAsync();
    if (!permission.granted) {
      toast.show({ message: 'Autorisez l’appareil photo dans les réglages pour photographier votre article.', icon: 'camera-outline', duration: 4500 });
      return;
    }
    const result = await ImagePicker.launchCameraAsync({ mediaTypes: ['images'], quality: 1 });
    onAdd(toAssets(result));
  }

  return (
    <View className="gap-2">
      <View className="flex-row items-center justify-between">
        <Text className="text-sm font-medium text-navy">Photos</Text>
        <Text className="text-xs text-muted">
          {photos.length}/{max} · la première est la photo de couverture
        </Text>
      </View>

      <View className="flex-row flex-wrap gap-2">
        {photos.map((photo, index) => (
          <View key={photo.id} className="h-28 w-[31.5%] overflow-hidden rounded-xl bg-surface">
            <Pressable
              accessibilityRole="button"
              accessibilityLabel={index === 0 ? 'Photo de couverture' : 'Mettre en photo de couverture'}
              disabled={index === 0 || photo.status !== 'done'}
              onPress={() => onMakeCover(photo.id)}
              style={{ position: 'absolute', top: 0, left: 0, right: 0, bottom: 0 }}>
              <Image source={{ uri: photo.uri }} contentFit="cover" draggable={false} style={{ width: '100%', height: '100%' }} />
            </Pressable>

            {index === 0 ? (
              <View className="absolute bottom-0 left-0 right-0 bg-black/50 py-0.5">
                <Text className="text-center text-xs font-semibold text-white">Couverture</Text>
              </View>
            ) : null}

            {photo.status === 'uploading' ? (
              <View className="absolute inset-0 items-center justify-center bg-black/40" accessibilityLabel="Envoi en cours">
                <ActivityIndicator color={colors.white} />
              </View>
            ) : null}

            {photo.status === 'error' ? (
              <Pressable
                accessibilityRole="button"
                accessibilityLabel="Renvoyer la photo"
                onPress={() => onRetry(photo.id)}
                className="absolute inset-0 items-center justify-center gap-1 bg-black/60">
                <Ionicons name="refresh" size={24} color={colors.white} />
                <Text className="text-xs font-semibold text-white">Réessayer</Text>
              </Pressable>
            ) : null}

            <Pressable
              accessibilityRole="button"
              accessibilityLabel="Retirer la photo"
              hitSlop={6}
              onPress={() => onRemove(photo.id)}
              className="absolute right-1 top-1 h-6 w-6 items-center justify-center rounded-full bg-black/60">
              <Ionicons name="close" size={14} color={colors.white} />
            </Pressable>
          </View>
        ))}

        {photos.length < max ? (
          <Pressable
            accessibilityRole="button"
            accessibilityLabel="Ajouter des photos"
            onPress={() => setSheetOpen(true)}
            className={`h-28 w-[31.5%] items-center justify-center gap-1 rounded-xl border-2 border-dashed bg-brand-soft active:opacity-70 ${error ? 'border-red-400' : 'border-brand/40'}`}>
            <Ionicons name="camera-outline" size={28} color={colors.brand} />
            <Text className="text-xs font-semibold text-brand">Ajouter</Text>
          </Pressable>
        ) : null}
      </View>

      {error ? <Text className="text-sm text-danger">{error}</Text> : null}

      {/* La raison exacte de chaque échec : sans elle, impossible de comprendre pourquoi une photo n'est pas partie */}
      {photos.map((photo, index) =>
        photo.status === 'error' && photo.error ? (
          <Text key={photo.id} className="text-sm text-danger" accessibilityRole="alert">
            Photo {index + 1} : {photo.error}
          </Text>
        ) : null,
      )}

      <ActionSheet
        visible={sheetOpen}
        title="Ajouter des photos"
        onClose={() => setSheetOpen(false)}
        actions={[
          // L'appareil photo n'existe pas dans le navigateur (utilisé seulement pour les tests)
          ...(Platform.OS === 'web' ? [] : [{ label: 'Prendre une photo', icon: 'camera' as const, onPress: () => void fromCamera() }]),
          { label: 'Choisir dans la galerie', icon: 'images' as const, onPress: () => void fromGallery() },
        ]}
      />
    </View>
  );
}
