import { useQueryClient } from '@tanstack/react-query';
import { createContext, useCallback, useContext, useEffect, useMemo, useState, type ReactNode } from 'react';

import type { User } from '@/lib/types';
import { ApiError, setUnauthorizedHandler } from '@/services/api';
import { authService, type RegisterPayload } from '@/services/auth';
import { unregisterPush } from '@/services/push';
import { clearToken, getToken, saveToken } from '@/services/storage';

type Status = 'loading' | 'signedOut' | 'signedIn' | 'error';

interface AuthContextValue {
  status: Status;
  user: User | null;
  errorMessage: string | null;
  signIn: (email: string, password: string) => Promise<void>;
  signUp: (payload: RegisterPayload) => Promise<void>;
  signOut: () => Promise<void>;
  /** Relance le chargement de la session (après une erreur réseau). */
  retry: () => void;
  /** Recharge le profil (ex. solde du portefeuille après une vente). */
  refreshUser: () => Promise<void>;
}

const AuthContext = createContext<AuthContextValue | null>(null);

export function AuthProvider({ children }: { children: ReactNode }) {
  const queryClient = useQueryClient();
  const [status, setStatus] = useState<Status>('loading');
  const [user, setUser] = useState<User | null>(null);
  const [errorMessage, setErrorMessage] = useState<string | null>(null);

  const resetLocalSession = useCallback(async () => {
    await clearToken();
    queryClient.clear();
    setUser(null);
    setStatus('signedOut');
  }, [queryClient]);

  const loadSession = useCallback(async () => {
    setStatus('loading');
    setErrorMessage(null);

    const token = await getToken();
    if (!token) {
      setStatus('signedOut');
      return;
    }

    try {
      const { user: me } = await authService.me();
      setUser(me);
      setStatus('signedIn');
    } catch (error) {
      if (error instanceof ApiError && error.status === 401) {
        await resetLocalSession(); // token expiré ou révoqué
      } else {
        // Réseau coupé ou serveur qui se réveille : on ne déconnecte pas l'utilisateur
        setErrorMessage(error instanceof ApiError ? error.message : 'Impossible de charger votre session.');
        setStatus('error');
      }
    }
  }, [resetLocalSession]);

  useEffect(() => {
    void loadSession();
  }, [loadSession]);

  // Un 401 sur une route protégée (token révoqué) renvoie vers l'écran de connexion
  useEffect(() => {
    setUnauthorizedHandler(() => void resetLocalSession());
    return () => setUnauthorizedHandler(null);
  }, [resetLocalSession]);

  const startSession = useCallback(async (token: string, me: User) => {
    await saveToken(token);
    setUser(me);
    setStatus('signedIn');
  }, []);

  const value = useMemo<AuthContextValue>(
    () => ({
      status,
      user,
      errorMessage,
      signIn: async (email, password) => {
        const { token, user: me } = await authService.login(email.trim().toLowerCase(), password);
        await startSession(token, me);
      },
      signUp: async (payload) => {
        const { token, user: me } = await authService.register({
          ...payload,
          email: payload.email.trim().toLowerCase(),
        });
        await startSession(token, me);
      },
      signOut: async () => {
        await unregisterPush();
        try {
          await authService.logout();
        } catch {
          // hors ligne : on déconnecte quand même localement
        }
        await resetLocalSession();
      },
      retry: () => void loadSession(),
      refreshUser: async () => {
        try {
          const { user: me } = await authService.me();
          setUser(me);
        } catch {
          // sans importance : le solde sera rechargé à la prochaine ouverture
        }
      },
    }),
    [status, user, errorMessage, startSession, resetLocalSession, loadSession],
  );

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>;
}

export function useAuth(): AuthContextValue {
  const context = useContext(AuthContext);
  if (!context) throw new Error('useAuth doit être utilisé dans <AuthProvider>.');
  return context;
}
