import { useEffect, useState } from 'react';
import { KeyboardAvoidingView, Modal, Platform, Pressable, ScrollView, Text, View } from 'react-native';

import { ApiError } from '@/services/api';
import { REPORT_REASONS, trustService } from '@/services/trust';
import type { ReportReason } from '@/lib/types';
import { Button } from './Button';
import { TextField } from './TextField';

interface ReportSheetProps {
  visible: boolean;
  targetType: 'item' | 'user';
  targetId: string;
  onClose: () => void;
  /** Appelé avec le message du serveur une fois le signalement transmis. */
  onDone: (message: string) => void;
}

/** Signalement d'un article ou d'un utilisateur : motif obligatoire, précisions facultatives. */
export function ReportSheet({ visible, targetType, targetId, onClose, onDone }: ReportSheetProps) {
  const [reason, setReason] = useState<ReportReason | null>(null);
  const [details, setDetails] = useState('');
  const [error, setError] = useState<string | null>(null);
  const [loading, setLoading] = useState(false);

  useEffect(() => {
    if (visible) {
      setReason(null);
      setDetails('');
      setError(null);
      setLoading(false);
    }
  }, [visible]);

  async function submit() {
    if (!reason) {
      setError('Choisissez un motif.');
      return;
    }
    setLoading(true);
    setError(null);
    try {
      const { message } = await trustService.report({ target_type: targetType, target_id: targetId, reason, ...(details.trim() ? { details: details.trim() } : {}) });
      onDone(message);
    } catch (e) {
      setError(e instanceof ApiError ? e.message : 'Signalement impossible. Réessayez.');
      setLoading(false);
    }
  }

  return (
    <Modal visible={visible} transparent animationType="slide" onRequestClose={onClose}>
      <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : undefined} className="flex-1 justify-end">
        <Pressable accessibilityLabel="Fermer" className="absolute inset-0 bg-black/40" onPress={onClose} />
        <ScrollView className="max-h-[90%] rounded-t-3xl bg-white" contentContainerClassName="gap-4 p-5 pb-8" keyboardShouldPersistTaps="handled">
          <View className="gap-1.5">
            <Text className="text-xl font-bold text-navy">{targetType === 'item' ? 'Signaler cet article' : 'Signaler cet utilisateur'}</Text>
            <Text className="text-sm leading-5 text-muted">Notre équipe examine chaque signalement. Le vendeur n’est pas prévenu.</Text>
          </View>

          <View className="flex-row flex-wrap gap-2">
            {REPORT_REASONS.map((r) => {
              const selected = reason === r.value;
              return (
                <Pressable
                  key={r.value}
                  accessibilityRole="radio"
                  accessibilityState={{ selected }}
                  accessibilityLabel={r.label}
                  onPress={() => {
                    setReason(r.value);
                    setError(null);
                  }}
                  className={`rounded-full px-4 py-2 ${selected ? 'bg-navy' : 'bg-surface'}`}>
                  <Text className={`text-sm font-semibold ${selected ? 'text-white' : 'text-navy'}`}>{r.label}</Text>
                </Pressable>
              );
            })}
          </View>

          <TextField label="Précisions (facultatif)" value={details} onChangeText={setDetails} multiline maxLength={500} style={{ minHeight: 80, textAlignVertical: 'top', paddingTop: 12, height: undefined }} />
          {error ? <Text className="text-sm text-danger">{error}</Text> : null}

          <View className="gap-2">
            <Button title="Envoyer le signalement" onPress={submit} loading={loading} />
            <Button title="Annuler" variant="ghost" onPress={onClose} disabled={loading} />
          </View>
        </ScrollView>
      </KeyboardAvoidingView>
    </Modal>
  );
}
