import { useEffect, useState } from 'react';
import { KeyboardAvoidingView, Modal, Platform, Pressable, Text, View } from 'react-native';

import { Button } from '@/components/ui/Button';
import { TextField } from '@/components/ui/TextField';
import { formatPrice, suggestedOffers } from '@/lib/format';
import { ApiError } from '@/services/api';

interface OfferSheetProps {
  visible: boolean;
  itemTitle: string;
  price: string;
  currency?: string;
  onClose: () => void;
  /** Envoie l'offre ; peut lever une ApiError dont le message est affiché dans la fenêtre. */
  onSubmit: (amount: number) => Promise<void>;
}

/** Fenêtre « Faire une offre » : montant libre ou suggestions, validé avant l'envoi. */
export function OfferSheet({ visible, itemTitle, price, currency = 'XOF', onClose, onSubmit }: OfferSheetProps) {
  const [value, setValue] = useState('');
  const [error, setError] = useState<string | null>(null);
  const [loading, setLoading] = useState(false);

  useEffect(() => {
    if (visible) {
      setValue('');
      setError(null);
      setLoading(false);
    }
  }, [visible]);

  const asking = Number(price);
  const suggestions = suggestedOffers(price);

  async function submit() {
    const amount = Number(value.replace(/\s/g, ''));
    if (!Number.isFinite(amount) || amount <= 0) {
      setError('Saisissez un montant valide.');
      return;
    }
    if (amount >= asking) {
      setError(`L’offre doit être inférieure au prix demandé (${formatPrice(price, currency)}).`);
      return;
    }
    setLoading(true);
    setError(null);
    try {
      await onSubmit(Math.round(amount));
    } catch (e) {
      setError(e instanceof ApiError ? (e.fieldError('offer_amount') ?? e.message) : 'Envoi impossible. Réessayez.');
      setLoading(false);
    }
  }

  return (
    <Modal visible={visible} transparent animationType="slide" onRequestClose={onClose}>
      <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : undefined} className="flex-1 justify-end">
        <Pressable accessibilityLabel="Fermer" className="absolute inset-0 bg-black/40" onPress={onClose} />
        <View className="gap-4 rounded-t-3xl bg-white p-5 pb-8">
          <View className="gap-1">
            <Text className="text-xl font-bold text-navy">Faire une offre</Text>
            <Text className="text-sm text-muted" numberOfLines={2}>
              {itemTitle} · prix demandé {formatPrice(price, currency)}
            </Text>
          </View>

          {suggestions.length > 0 ? (
            <View className="flex-row flex-wrap gap-2">
              {suggestions.map((amount) => (
                <Pressable
                  key={amount}
                  accessibilityRole="button"
                  onPress={() => {
                    setValue(String(amount));
                    setError(null);
                  }}
                  className={`rounded-full border px-4 py-2 ${Number(value) === amount ? 'border-brand bg-brand-soft' : 'border-line bg-white'}`}>
                  <Text className={`text-sm font-semibold ${Number(value) === amount ? 'text-brand' : 'text-navy'}`}>
                    {formatPrice(amount, currency)}
                  </Text>
                </Pressable>
              ))}
            </View>
          ) : null}

          <TextField
            label="Montant de votre offre"
            value={value}
            onChangeText={(text) => {
              setValue(text.replace(/[^0-9]/g, ''));
              setError(null);
            }}
            keyboardType="number-pad"
            placeholder="ex. 7000"
            error={error ?? undefined}
          />

          <View className="gap-2">
            <Button title="Envoyer l’offre" onPress={submit} loading={loading} />
            <Button title="Annuler" variant="ghost" onPress={onClose} disabled={loading} />
          </View>
        </View>
      </KeyboardAvoidingView>
    </Modal>
  );
}
