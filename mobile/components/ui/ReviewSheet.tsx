import { Ionicons } from '@expo/vector-icons';
import { useEffect, useState } from 'react';
import { KeyboardAvoidingView, Modal, Platform, Pressable, Text, View } from 'react-native';

import { colors } from '@/lib/theme';
import { ApiError } from '@/services/api';
import { trustService } from '@/services/trust';
import { Button } from './Button';
import { TextField } from './TextField';

interface ReviewSheetProps {
  visible: boolean;
  orderId: string;
  /** Nom de la personne notée. */
  name: string;
  onClose: () => void;
  onDone: (review: { rating: number; comment: string | null }) => void;
}

/** Note de 1 à 5 étoiles et commentaire facultatif, une seule fois par vente. */
export function ReviewSheet({ visible, orderId, name, onClose, onDone }: ReviewSheetProps) {
  const [rating, setRating] = useState(0);
  const [comment, setComment] = useState('');
  const [error, setError] = useState<string | null>(null);
  const [loading, setLoading] = useState(false);

  useEffect(() => {
    if (visible) {
      setRating(0);
      setComment('');
      setError(null);
      setLoading(false);
    }
  }, [visible]);

  async function submit() {
    if (rating < 1) {
      setError('Choisissez une note de 1 à 5.');
      return;
    }
    setLoading(true);
    setError(null);
    try {
      onDone(await trustService.reviewOrder(orderId, rating, comment.trim() || undefined));
    } catch (e) {
      setError(e instanceof ApiError ? e.message : 'Envoi impossible. Réessayez.');
      setLoading(false);
    }
  }

  return (
    <Modal visible={visible} transparent animationType="slide" onRequestClose={onClose}>
      <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : undefined} className="flex-1 justify-end">
        <Pressable accessibilityLabel="Fermer" className="absolute inset-0 bg-black/40" onPress={onClose} />
        <View className="gap-4 rounded-t-3xl bg-white p-5 pb-8">
          <View className="gap-1.5">
            <Text className="text-xl font-bold text-navy">Noter {name}</Text>
            <Text className="text-sm leading-5 text-muted">Votre avis aide les autres membres. Il sera visible sur son profil.</Text>
          </View>

          <View className="flex-row justify-center gap-2">
            {[1, 2, 3, 4, 5].map((n) => (
              <Pressable key={n} accessibilityRole="button" accessibilityLabel={`${n} étoile${n > 1 ? 's' : ''}`} accessibilityState={{ selected: rating >= n }} onPress={() => { setRating(n); setError(null); }} hitSlop={6}>
                <Ionicons name={rating >= n ? 'star' : 'star-outline'} size={40} color={colors.star} />
              </Pressable>
            ))}
          </View>

          <TextField label="Commentaire (facultatif)" value={comment} onChangeText={setComment} multiline maxLength={300} style={{ minHeight: 80, textAlignVertical: 'top', paddingTop: 12, height: undefined }} />
          {error ? <Text className="text-sm text-danger">{error}</Text> : null}

          <View className="gap-2">
            <Button title="Publier mon avis" onPress={submit} loading={loading} />
            <Button title="Plus tard" variant="ghost" onPress={onClose} disabled={loading} />
          </View>
        </View>
      </KeyboardAvoidingView>
    </Modal>
  );
}
