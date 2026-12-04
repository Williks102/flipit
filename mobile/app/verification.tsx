import { Ionicons } from '@expo/vector-icons';
import { Image } from 'expo-image';
import * as ImagePicker from 'expo-image-picker';
import { Stack, router } from 'expo-router';
import { useState } from 'react';
import { ScrollView, Text, View } from 'react-native';

import { Button } from '@/components/ui/Button';
import { useAuth } from '@/hooks/useAuth';
import { useToast } from '@/hooks/useToast';
import { colors } from '@/lib/theme';
import { ApiError } from '@/services/api';
import { trustService } from '@/services/trust';
import { prepareImage, uploadPhoto } from '@/services/upload';

/** Demande du badge « vendeur vérifié » : une photo de pièce d'identité, envoyée en accès privé, vue par l'équipe seulement. */
export default function VerificationScreen() {
  const { user, refreshUser } = useAuth();
  const toast = useToast();
  const [photo, setPhoto] = useState<{ uri: string; width: number; height: number } | null>(null);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState<string | null>(null);

  if (!user) return null;
  const status = user.verification_status;

  async function pick(camera: boolean) {
    setError(null);
    if (camera) {
      const permission = await ImagePicker.requestCameraPermissionsAsync();
      if (!permission.granted) {
        setError('Autorisez l’appareil photo pour photographier votre pièce.');
        return;
      }
    }
    const result = camera
      ? await ImagePicker.launchCameraAsync({ mediaTypes: ['images'], quality: 1 })
      : await ImagePicker.launchImageLibraryAsync({ mediaTypes: ['images'], quality: 1 });
    const asset = result.canceled ? null : result.assets[0];
    if (asset) setPhoto({ uri: asset.uri, width: asset.width, height: asset.height });
  }

  async function submit() {
    if (!photo) return;
    setLoading(true);
    setError(null);
    try {
      const prepared = await prepareImage(photo.uri, photo.width, photo.height);
      const publicId = await uploadPhoto(prepared, 'identity');
      await trustService.requestVerification(publicId);
      await refreshUser();
      toast.show({ message: 'Demande envoyée', icon: 'checkmark-circle', iconColor: '#22c55e' });
      router.back();
    } catch (e) {
      setError(e instanceof ApiError || e instanceof Error ? e.message : 'Envoi impossible. Réessayez.');
    } finally {
      setLoading(false);
    }
  }

  return (
    <ScrollView className="flex-1 bg-white" contentContainerClassName="gap-5 p-5 pb-10">
      <Stack.Screen options={{ title: 'Vendeur vérifié', headerShown: true }} />

      <View className="items-center gap-2 rounded-2xl bg-surface p-5">
        <Ionicons name={status === 'approved' ? 'checkmark-circle' : status === 'pending' ? 'time-outline' : 'shield-checkmark-outline'} size={44} color={status === 'approved' ? colors.success : colors.brand} />
        <Text className="text-center text-xl font-bold text-navy">
          {status === 'approved' ? 'Votre identité est vérifiée' : status === 'pending' ? 'Demande en cours d’examen' : 'Obtenez le badge « vérifié »'}
        </Text>
        <Text className="text-center text-base leading-6 text-muted">
          {status === 'approved'
            ? 'Le badge apparaît sur vos articles et votre profil.'
            : status === 'pending'
              ? 'Notre équipe examine votre pièce. Vous serez notifié de la décision.'
              : 'Les acheteurs font plus confiance aux vendeurs vérifiés. Envoyez une photo nette de votre pièce d’identité (CNI, passeport ou permis).'}
        </Text>
      </View>

      {status === 'none' || status === 'rejected' ? (
        <View className="gap-4">
          {status === 'rejected' ? <Text className="rounded-xl bg-amber-50 p-3 text-sm text-amber-800">Votre dernière demande n’a pas été acceptée. Vous pouvez envoyer une nouvelle photo.</Text> : null}
          <Text className="text-sm leading-5 text-muted">
            Votre pièce est stockée en accès privé, vue uniquement par l’équipe, puis supprimée dès la décision prise.
          </Text>
          {photo ? <Image source={{ uri: photo.uri }} contentFit="cover" style={{ width: '100%', height: 200, borderRadius: 12 }} accessibilityLabel="Aperçu de la pièce d’identité" /> : null}
          <View className="flex-row gap-2">
            <View className="flex-1">
              <Button title="Prendre en photo" variant="secondary" icon="camera-outline" onPress={() => void pick(true)} disabled={loading} />
            </View>
            <View className="flex-1">
              <Button title="Galerie" variant="secondary" icon="images-outline" onPress={() => void pick(false)} disabled={loading} />
            </View>
          </View>
          {error ? <Text className="text-sm text-danger">{error}</Text> : null}
          <Button title="Envoyer ma demande" onPress={submit} loading={loading} disabled={!photo} />
        </View>
      ) : null}
    </ScrollView>
  );
}
