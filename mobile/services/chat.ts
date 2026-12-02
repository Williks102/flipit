import type { ChatMessage, ConversationSummary, OfferStatus } from '@/lib/types';
import { api } from './api';

export type OutgoingMessage = { type?: 'text'; content: string } | { type: 'offer'; offer_amount: number; content?: string };

export const chatService = {
  list: () => api<{ data: ConversationSummary[] }>('/conversations').then((r) => r.data),

  get: (id: string) => api<{ data: ConversationSummary }>(`/conversations/${id}`).then((r) => r.data),

  /** Crée la conversation de l'acheteur autour d'un article, ou renvoie celle qui existe déjà. */
  open: (itemId: string) =>
    api<{ data: ConversationSummary }>('/conversations', { method: 'POST', body: { item_id: itemId } }).then((r) => r.data),

  /** Les derniers messages (jusqu'à 100), du plus ancien au plus récent. */
  messages: (id: string, signal?: AbortSignal) =>
    api<{ data: ChatMessage[] }>(`/conversations/${id}/messages`, { query: { limit: 100 }, signal }).then((r) => r.data),

  send: (id: string, message: OutgoingMessage) =>
    api<{ data: ChatMessage }>(`/conversations/${id}/messages`, { method: 'POST', body: message }).then((r) => r.data),

  /** Marque la conversation comme lue pour l'utilisateur. */
  markRead: (id: string) => api<{ data: { unread_count: number } }>(`/conversations/${id}/read`, { method: 'POST' }),

  /** Total de messages non lus (pastille de l'onglet Messages). */
  unread: () => api<{ data: { messages: number; conversations: number } }>('/conversations/unread').then((r) => r.data),

  respondToOffer: (messageId: string, status: Exclude<OfferStatus, 'pending'>) =>
    api<{ data: ChatMessage }>(`/messages/${messageId}/offer`, { method: 'PATCH', body: { status } }).then((r) => r.data),
};
