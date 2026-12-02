import { Link } from 'expo-router';
import { useState } from 'react';
import { KeyboardAvoidingView, Platform, ScrollView, Text, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';

import { Button } from '@/components/ui/Button';
import { Logo } from '@/components/ui/Logo';
import { TextField } from '@/components/ui/TextField';
import { useAuth } from '@/hooks/useAuth';
import { ApiError } from '@/services/api';

export default function LoginScreen() {
  const { signIn } = useAuth();
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState<ApiError | Error | null>(null);

  const emailError = error instanceof ApiError ? error.fieldError('email') : undefined;
  const generalError = error && !emailError ? error.message : undefined;

  async function submit() {
    if (!email.trim() || !password) {
      setError(new Error('Saisissez votre e-mail et votre mot de passe.'));
      return;
    }
    setLoading(true);
    setError(null);
    try {
      await signIn(email, password);
    } catch (e) {
      setError(e instanceof Error ? e : new Error('Connexion impossible.'));
    } finally {
      setLoading(false);
    }
  }

  return (
    <SafeAreaView className="flex-1 bg-white">
      <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : undefined} className="flex-1">
        <ScrollView contentContainerClassName="grow justify-center gap-6 p-6" keyboardShouldPersistTaps="handled">
          <View className="items-center gap-2">
            <Logo size={132} />
            <Text className="text-center text-base text-muted">Swipe, craque, achète en toute sécurité.</Text>
          </View>

          <View className="gap-4">
            <TextField
              label="E-mail"
              value={email}
              onChangeText={setEmail}
              keyboardType="email-address"
              autoCapitalize="none"
              autoComplete="email"
              autoCorrect={false}
              error={emailError}
            />
            <TextField
              label="Mot de passe"
              value={password}
              onChangeText={setPassword}
              secureTextEntry
              autoComplete="current-password"
              onSubmitEditing={submit}
            />
            {generalError ? <Text className="text-sm text-red-600">{generalError}</Text> : null}
            <Button title="Se connecter" onPress={submit} loading={loading} />
          </View>

          <View className="flex-row justify-center gap-1">
            <Text className="text-muted">Pas encore de compte ?</Text>
            <Link href="/register" className="font-semibold text-brand">
              Créer un compte
            </Link>
          </View>
        </ScrollView>
      </KeyboardAvoidingView>
    </SafeAreaView>
  );
}
