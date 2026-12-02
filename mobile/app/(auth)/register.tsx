import { Link } from 'expo-router';
import { useState } from 'react';
import { KeyboardAvoidingView, Platform, ScrollView, Text, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';

import { Button } from '@/components/ui/Button';
import { Logo } from '@/components/ui/Logo';
import { TextField } from '@/components/ui/TextField';
import { useAuth } from '@/hooks/useAuth';
import { ApiError } from '@/services/api';

export default function RegisterScreen() {
  const { signUp } = useAuth();
  const [form, setForm] = useState({ full_name: '', email: '', phone: '+225', password: '', commune: '' });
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
    setLoading(true);
    setError(null);
    try {
      await signUp({
        full_name: form.full_name.trim(),
        email: form.email,
        phone: form.phone.trim(),
        password: form.password,
        commune: form.commune.trim() || undefined,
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
