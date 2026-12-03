import { useQueryClient } from '@tanstack/react-query';
import { Stack } from 'expo-router';
import { useState } from 'react';
import { KeyboardAvoidingView, Platform, Pressable, RefreshControl, ScrollView, Text, View } from 'react-native';

import { ChipSelect } from '@/components/sell/ChipSelect';
import { Badge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { ErrorState } from '@/components/ui/ErrorState';
import { LoadingView } from '@/components/ui/LoadingView';
import { ReasonSheet } from '@/components/ui/ReasonSheet';
import { TextField } from '@/components/ui/TextField';
import { useAuth } from '@/hooks/useAuth';
import { useToast } from '@/hooks/useToast';
import { WITHDRAWALS_KEY, useWithdrawals } from '@/hooks/useWithdrawals';
import { WITHDRAWAL_STATUS, formatDateTime, formatPrice } from '@/lib/format';
import { colors } from '@/lib/theme';
import type { Withdrawal } from '@/lib/types';
import { ApiError } from '@/services/api';
import { walletService } from '@/services/wallet';

type Errors = Partial<Record<'amount' | 'method' | 'phone' | 'general', string>>;

/** Retirer ses gains : l'argent est réservé dès la demande, puis envoyé par Mobile Money par notre équipe. */
export default function WalletScreen() {
  const { user, refreshUser } = useAuth();
  const toast = useToast();
  const queryClient = useQueryClient();
  const { data, isLoading, isError, error, refetch, isRefetching } = useWithdrawals();

  const [amount, setAmount] = useState('');
  const [method, setMethod] = useState<string | null>(null);
  const [phone, setPhone] = useState(user?.phone ?? '');
  const [errors, setErrors] = useState<Errors>({});
  const [sending, setSending] = useState(false);
  const [cancelTarget, setCancelTarget] = useState<Withdrawal | null>(null);

  if (isLoading) return <LoadingView />;
  if (isError || !data) return <ErrorState message={error?.message ?? 'Impossible de charger votre portefeuille.'} onRetry={() => void refetch()} />;

  const { balance, min_withdrawal: min, methods } = data.meta;
  const open = data.data.find((w) => w.status === 'requested');
  const amountNumber = Number(amount);

  const refreshAll = () => {
    void queryClient.invalidateQueries({ queryKey: WITHDRAWALS_KEY });
    void refreshUser();
  };

  async function submit() {
    const found: Errors = {};
    if (!amount || !(amountNumber > 0)) found.amount = 'Indiquez le montant à retirer.';
    else if (amountNumber < min) found.amount = `Le retrait minimum est de ${formatPrice(min)}.`;
    else if (amountNumber > Number(balance)) found.amount = 'Montant supérieur à votre solde disponible.';
    if (!method) found.method = 'Choisissez où recevoir l’argent.';
    if (phone.replace(/\s/g, '').length < 8) found.phone = 'Indiquez le numéro qui recevra l’argent.';
    setErrors(found);
    if (Object.keys(found).length > 0) return;

    setSending(true);
    try {
      await walletService.request({ amount: Math.round(amountNumber), method: method as string, phone });
      setAmount('');
      refreshAll();
      toast.show({ message: 'Demande envoyée : vous serez payé rapidement', icon: 'checkmark-circle', iconColor: '#22c55e', duration: 4000 });
    } catch (e) {
      if (e instanceof ApiError && e.errors) {
        setErrors({ amount: e.fieldError('amount'), method: e.fieldError('method'), phone: e.fieldError('phone'), general: e.message });
      } else {
        setErrors({ general: e instanceof ApiError ? e.message : 'Demande impossible. Réessayez.' });
      }
    } finally {
      setSending(false);
    }
  }

  return (
    <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : undefined} className="flex-1 bg-white">
      <Stack.Screen options={{ title: 'Mon portefeuille' }} />
      <ScrollView
        contentContainerClassName="gap-5 p-4 pb-10"
        keyboardShouldPersistTaps="handled"
        refreshControl={<RefreshControl refreshing={isRefetching} onRefresh={() => void refetch()} tintColor={colors.brand} />}>
        <View className="gap-1 rounded-2xl bg-navy p-4">
          <Text className="text-sm text-white/70">Solde disponible</Text>
          <Text className="text-3xl font-extrabold text-white" accessibilityLabel={`Solde disponible : ${formatPrice(balance)}`}>
            {formatPrice(balance)}
          </Text>
          {open ? <Text className="text-xs text-white/70">{formatPrice(open.amount)} en cours de retrait ne sont plus comptés ici.</Text> : null}
        </View>

        {open ? (
          <View className="gap-3 rounded-2xl border border-amber-300 bg-amber-50 p-4">
            <Text className="text-base font-bold text-amber-800">Retrait en cours</Text>
            <Text className="text-base leading-6 text-ink">
              {formatPrice(open.amount)} seront envoyés par {open.method_label} au {open.phone}. Nous traitons les demandes dès que possible.
            </Text>
            <Button title="Annuler cette demande" variant="secondary" size="sm" icon="close-circle-outline" onPress={() => setCancelTarget(open)} />
          </View>
        ) : Number(balance) < min ? (
          <View className="gap-1 rounded-2xl bg-surface p-4">
            <Text className="text-base font-semibold text-navy">Retirer mes gains</Text>
            <Text className="text-sm leading-5 text-muted">
              Le retrait minimum est de {formatPrice(min)}. Votre solde augmente à chaque vente confirmée par code PIN.
            </Text>
          </View>
        ) : (
          <View className="gap-4 rounded-2xl border border-line p-4">
            <Text className="text-lg font-bold text-navy">Retirer mes gains</Text>

            <View className="gap-1.5">
              <TextField
                label="Montant (FCFA)"
                value={amount}
                onChangeText={(text) => {
                  setAmount(text.replace(/[^0-9]/g, ''));
                  setErrors((current) => ({ ...current, amount: undefined, general: undefined }));
                }}
                keyboardType="number-pad"
                placeholder={`Minimum ${min}`}
                error={errors.amount}
              />
              <Pressable accessibilityRole="button" accessibilityLabel="Tout retirer" onPress={() => setAmount(String(Math.floor(Number(balance))))} hitSlop={8}>
                <Text className="text-sm font-semibold text-brand">Tout retirer ({formatPrice(balance)})</Text>
              </Pressable>
            </View>

            <ChipSelect
              label="Recevoir sur"
              options={methods}
              value={method}
              onChange={(value) => {
                setMethod(value);
                setErrors((current) => ({ ...current, method: undefined }));
              }}
              error={errors.method}
            />

            <TextField
              label="Numéro Mobile Money"
              value={phone}
              onChangeText={(text) => {
                setPhone(text);
                setErrors((current) => ({ ...current, phone: undefined }));
              }}
              keyboardType="phone-pad"
              placeholder="+225 07 00 00 00 00"
              error={errors.phone}
            />

            {errors.general && !errors.amount && !errors.method && !errors.phone ? <Text className="text-sm text-danger">{errors.general}</Text> : null}

            <Button title="Demander le retrait" icon="cash-outline" onPress={submit} loading={sending} />
            <Text className="text-xs leading-5 text-muted">
              Le montant est retiré de votre solde dès la demande. Notre équipe vous envoie l’argent par Mobile Money ; vous recevez une notification.
            </Text>
          </View>
        )}

        <View className="gap-3">
          <Text className="text-lg font-bold text-navy">Historique des retraits</Text>
          {data.data.length === 0 ? (
            <Text className="text-sm text-muted">Aucun retrait pour l’instant.</Text>
          ) : (
            data.data.map((withdrawal) => <WithdrawalRow key={withdrawal.id} withdrawal={withdrawal} />)
          )}
        </View>
      </ScrollView>

      <ReasonSheet
        visible={!!cancelTarget}
        title="Annuler ce retrait ?"
        message="Le montant est remis dans votre solde."
        confirmLabel="Annuler le retrait"
        destructive
        requireReason={false}
        onClose={() => setCancelTarget(null)}
        onSubmit={async () => {
          if (!cancelTarget) return;
          await walletService.cancel(cancelTarget.id);
          refreshAll();
          setCancelTarget(null);
          toast.show({ message: 'Retrait annulé : montant rendu à votre solde', icon: 'checkmark-circle', iconColor: '#22c55e' });
        }}
      />
    </KeyboardAvoidingView>
  );
}

function WithdrawalRow({ withdrawal }: { withdrawal: Withdrawal }) {
  const status = WITHDRAWAL_STATUS[withdrawal.status];
  return (
    <View className="gap-1.5 rounded-2xl border border-line p-3" accessibilityLabel={`Retrait de ${formatPrice(withdrawal.amount)}, ${status.label}`}>
      <View className="flex-row items-center justify-between gap-2">
        <Text className="text-base font-bold text-ink">{formatPrice(withdrawal.amount)}</Text>
        <Badge text={status.label} tone={status.tone} />
      </View>
      <Text className="text-sm text-muted">
        {withdrawal.method_label} · {withdrawal.phone} · {formatDateTime(withdrawal.created_at)}
      </Text>
      {withdrawal.reference ? <Text className="text-xs text-muted">Référence : {withdrawal.reference}</Text> : null}
      {withdrawal.status === 'rejected' && withdrawal.note ? <Text className="text-sm text-danger">Motif : {withdrawal.note}</Text> : null}
    </View>
  );
}
