import { useEffect, useState } from 'react';
import { KeyboardAvoidingView, Modal, Platform, Pressable, Text, View } from 'react-native';

import { ApiError } from '@/services/api';
import { Button } from './Button';
import { TextField } from './TextField';

interface ReasonSheetProps {
  visible: boolean;
  title: string;
  message?: string;
  /** Texte du bouton de validation, ex. « Rembourser l'acheteur ». */
  confirmLabel: string;
  /** Action irréversible ou à risque : le bouton passe en rouge. */
  destructive?: boolean;
  /** false = simple confirmation, sans champ de saisie. */
  requireReason?: boolean;
  reasonLabel?: string;
  /** Valeur pré-remplie (ex. nom actuel d'une catégorie à renommer). */
  initialValue?: string;
  minLength?: number;
  /** Saisie masquée (ex. mot de passe) : une seule ligne. */
  secureReason?: boolean;
  /** Champ « montant » facultatif (ex. rembourser moins que le total) : préRempli avec `initial`, plafonné à `max`. */
  amountField?: { label: string; initial: number; max: number };
  onClose: () => void;
  /** Exécute l'action ; peut lever une ApiError dont le message est affiché dans la feuille. */
  onSubmit: (reason: string, amount?: number) => Promise<void>;
}

/**
 * Feuille de confirmation avec motif. Sert à toute action grave (remboursement, suspension, litige…) :
 * l'utilisateur doit confirmer explicitement, et la raison est transmise au serveur pour être journalisée.
 */
export function ReasonSheet({
  visible,
  title,
  message,
  confirmLabel,
  destructive = false,
  requireReason = true,
  reasonLabel = 'Motif',
  initialValue = '',
  minLength = 3,
  secureReason = false,
  amountField,
  onClose,
  onSubmit,
}: ReasonSheetProps) {
  const [reason, setReason] = useState('');
  const [error, setError] = useState<string | null>(null);
  const [loading, setLoading] = useState(false);
  const [amount, setAmount] = useState('');

  useEffect(() => {
    if (visible) {
      setAmount(amountField ? String(amountField.initial) : '');
      setReason(initialValue);
      setError(null);
      setLoading(false);
    }
  }, [visible, initialValue, amountField?.initial]);

  async function submit() {
    const text = reason.trim();
    if (requireReason && text.length < minLength) {
      setError(reasonLabel === 'Nom' ? `${reasonLabel} : ${minLength} caractères minimum.` : `Expliquez en quelques mots (${minLength} caractères minimum).`);
      return;
    }
    const value = amountField ? Number(amount.replace(/\s/g, '')) : undefined;
    if (amountField && (!Number.isInteger(value) || (value as number) < 1 || (value as number) > amountField.max)) {
      setError(`${amountField.label} : un montant entre 1 et ${amountField.max}.`);
      return;
    }
    setLoading(true);
    setError(null);
    try {
      await onSubmit(text, value);
    } catch (e) {
      setError(e instanceof ApiError ? (e.fieldError('reason') ?? e.fieldError('password') ?? e.fieldError('note') ?? e.fieldError('amount') ?? e.message) : 'Action impossible. Réessayez.');
      setLoading(false);
    }
  }

  return (
    <Modal visible={visible} transparent animationType="slide" onRequestClose={onClose}>
      <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : undefined} className="flex-1 justify-end">
        <Pressable accessibilityLabel="Fermer" className="absolute inset-0 bg-black/40" onPress={onClose} />
        <View className="gap-4 rounded-t-3xl bg-white p-5 pb-8">
          <View className="gap-1.5">
            <Text className="text-xl font-bold text-navy">{title}</Text>
            {message ? <Text className="text-sm leading-5 text-muted">{message}</Text> : null}
          </View>

          {amountField ? (
            <TextField
              label={amountField.label}
              value={amount}
              onChangeText={(text) => {
                setAmount(text.replace(/[^0-9]/g, ''));
                setError(null);
              }}
              keyboardType="number-pad"
            />
          ) : null}

          {requireReason ? (
            <TextField
              label={reasonLabel}
              value={reason}
              onChangeText={(text) => {
                setReason(text);
                setError(null);
              }}
              {...(secureReason ? { secureTextEntry: true, autoCapitalize: 'none' as const } : { multiline: true, style: { minHeight: 80, textAlignVertical: 'top' as const, paddingTop: 12, height: undefined } })}
              maxLength={500}
              error={error ?? undefined}
            />
          ) : error ? (
            <Text className="text-sm text-danger">{error}</Text>
          ) : null}

          <View className="gap-2">
            <Button title={confirmLabel} variant={destructive ? 'danger' : 'primary'} onPress={submit} loading={loading} />
            <Button title="Annuler" variant="ghost" onPress={onClose} disabled={loading} />
          </View>
        </View>
      </KeyboardAvoidingView>
    </Modal>
  );
}
