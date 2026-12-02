import { getToken } from './storage';

const BASE_URL = (process.env.EXPO_PUBLIC_API_URL ?? 'https://flipit-y7am.onrender.com/api').replace(/\/$/, '');

/**
 * Délai long : l'offre gratuite de Render s'endort et met jusqu'à ~1 minute à se réveiller.
 */
const TIMEOUT_MS = 60_000;

export class ApiError extends Error {
  constructor(
    public status: number,
    message: string,
    /** Erreurs de validation Laravel : { champ: ["message", ...] } */
    public errors?: Record<string, string[]>,
    /** Corps complet de la réponse d'erreur (données supplémentaires de l'API). */
    public data?: Record<string, unknown> | null,
  ) {
    super(message);
    this.name = 'ApiError';
  }

  /** Premier message de validation d'un champ, s'il existe. */
  fieldError(field: string): string | undefined {
    return this.errors?.[field]?.[0];
  }
}

type UnauthorizedHandler = () => void;
let onUnauthorized: UnauthorizedHandler | null = null;

/** Appelé quand l'API répond 401 sur une route protégée (token expiré ou révoqué). */
export function setUnauthorizedHandler(handler: UnauthorizedHandler | null): void {
  onUnauthorized = handler;
}

interface RequestOptions {
  method?: 'GET' | 'POST' | 'PATCH' | 'DELETE';
  body?: unknown;
  query?: Record<string, string | number | boolean | undefined | string[]>;
  signal?: AbortSignal;
  /** Routes publiques (inscription, connexion) : un 401 y signifie « identifiants incorrects ». */
  public?: boolean;
}

function buildQuery(query: RequestOptions['query']): string {
  if (!query) return '';
  const parts: string[] = [];
  for (const [key, value] of Object.entries(query)) {
    if (value === undefined) continue;
    if (Array.isArray(value)) {
      value.forEach((v) => parts.push(`${encodeURIComponent(`${key}[]`)}=${encodeURIComponent(v)}`));
    } else {
      parts.push(`${encodeURIComponent(key)}=${encodeURIComponent(String(value))}`);
    }
  }
  return parts.length ? `?${parts.join('&')}` : '';
}

export async function api<T>(path: string, options: RequestOptions = {}): Promise<T> {
  const { method = 'GET', body, query, signal, public: isPublic = false } = options;

  const headers: Record<string, string> = { Accept: 'application/json' };
  if (body !== undefined) headers['Content-Type'] = 'application/json';

  if (!isPublic) {
    const token = await getToken();
    if (token) headers.Authorization = `Bearer ${token}`;
  }

  const controller = new AbortController();
  const timeout = setTimeout(() => controller.abort(), TIMEOUT_MS);
  signal?.addEventListener('abort', () => controller.abort());

  let response: Response;
  try {
    response = await fetch(`${BASE_URL}${path}${buildQuery(query)}`, {
      method,
      headers,
      body: body !== undefined ? JSON.stringify(body) : undefined,
      signal: controller.signal,
    });
  } catch (error) {
    if (signal?.aborted) throw error; // annulation volontaire (React Query)
    throw new ApiError(0, 'Connexion impossible. Vérifiez votre réseau et réessayez.');
  } finally {
    clearTimeout(timeout);
  }

  const data = response.status === 204 ? null : await response.json().catch(() => null);

  if (!response.ok) {
    if (response.status === 401 && !isPublic) onUnauthorized?.();

    throw new ApiError(
      response.status,
      data?.message ?? 'Une erreur est survenue. Réessayez dans un instant.',
      data?.errors,
      data,
    );
  }

  return data as T;
}
