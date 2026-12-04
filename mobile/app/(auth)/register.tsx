import { Link, router } from 'expo-router';
import { Ionicons } from '@expo/vector-icons';
import { useState } from 'react';
import { KeyboardAvoidingView, Platform, Pressable, ScrollView, Text, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';

import { Button } from '@/components/ui/Button';
import { Logo } from '@/components/ui/Logo';
import { TextField } from '@/components/ui/TextField';
import { useAuth } from '@/hooks/useAuth';
import { colors } from '@/lib/theme';
import { ApiError } from '@/services/api';

export default function RegisterScreen() {
  const { signUp } = useAuth();
  const [form, setForm] = useState({ full_name: '', email: '', phone: '+225', password: '', commune: '' });
  const [accepted, setAccepted] = useState(false);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState<ApiError | Error | null>(null);

  const field = (name: string) => (error instanceof ApiError ? error.fieldError(name) : undefined);
  const hasFieldErrors = error instanceof ApiError && !!error.errors;
  const generalError = error && !hasFieldErrors ? error.message : undefined;

  const set = (key: keyof typeof form) => (value: string) => setForm((f) => ({ ...f, [key]: value }));

  async function submit() {
    if (!form.full_name.trim() || !form.email.trim() || !form.phone.trim() || !form.password) {
      setError(new Error('Remplissez tous les champs obligatoires.'));
      return;
    }
    if (!accepted) {
      setError(new Error('Acceptez les conditions d’utilisation pour créer votre compte.'));
      return;
    }
    setLoading(true);
    setError(null);
    try {
      await signUp({
        full_name: form.full_name.trim(),
        email: form.email,
        phone: form.phone.trim(),
        password: form.password,
        commune: form.commune.trim() || undefined,
        accept_terms: true,
      });
    } catch (e) {
      setError(e instanceof Error ? e : new Error("Inscription impossible."));
    } finally {
      setLoading(false);
    }
  }

  return (
    <SafeAreaView className="flex-1 bg-white">
      <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : undefined} className="flex-1">
        <ScrollView contentContainerClassName="grow justify-center gap-6 p-6" keyboardShouldPersistTaps="handled">
          <View className="items-center gap-2">
            <Logo size={88} />
            <Text className="text-3xl font-extrabold text-navy">Créer un compte</Text>
            <Text className="text-center text-base text-muted">Quelques secondes pour commencer à swiper.</Text>
          </View>

          <View className="gap-4">
            <TextField label="Nom complet" value={form.full_name} onChangeText={set('full_name')} autoComplete="name" error={field('full_name')} />
            <TextField
              label="E-mail"
              value={form.email}
              onChangeText={set('email')}
              keyboardType="email-address"
              autoCapitalize="none"
              autoComplete="email"
              autoCorrect={false}
              error={field('email')}
            />
            <TextField
              label="Téléphone"
              value={form.phone}
              onChangeText={set('phone')}
              keyboardType="phone-pad"
              autoComplete="tel"
              error={field('phone')}
            />
            <TextField
              label="Mot de passe (8 caractères minimum)"
              value={form.password}
              onChangeText={set('password')}
              secureTextEntry
              autoComplete="new-password"
              error={field('password')}
            />
            <TextField label="Commune (facultatif)" value={form.commune} onChangeText={set('commune')} placeholder="Cocody, Yopougon…" error={field('commune')} />
            <Pressable accessibilityRole="checkbox" accessibilityState={{ checked: accepted }} accessibilityLabel="J’accepte les conditions d’utilisation et la politique de confidentialité" onPress={() => setAccepted((v) => !v)} className="flex-row items-start gap-3">
              <Ionicons name={accepted ? 'checkbox' : 'square-outline'} size={24} color={accepted ? colors.brand : colors.muted} />
              <Text className="flex-1 text-sm leading-5 text-muted">
                J’accepte les{' '}
                <Text className="font-semibold text-brand" onPress={() => router.push({ pathname: '/legal/[doc]', params: { doc: 'terms' } })}>conditions d’utilisation</Text> et la{' '}
                <Text className="font-semibold text-brand" onPress={() => router.push({ pathname: '/legal/[doc]', params: { doc: 'privacy' } })}>politique de confidentialité</Text>.
              </Text>
            </Pressable>
            {field('accept_terms') ? <Text className="text-sm text-red-600">{field('accept_terms')}</Text> : null}
            {generalError ? <Text className="text-sm text-red-600">{generalError}</Text> : null}
            <Button title="Créer mon compte" onPress={submit} loading={loading} />
          </View>

          <View className="flex-row justify-center gap-1">
            <Text className="text-muted">Déjà inscrit ?</Text>
            <Link href="/login" className="font-semibold text-brand">
              Se connecter
            </Link>
          </View>
        </ScrollView>
      </KeyboardAvoidingView>
    </SafeAreaView>
  );
}
