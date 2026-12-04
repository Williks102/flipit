import { useState } from 'react';
import { Text, View } from 'react-native';

import { Badge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { formatMessageTime, formatPrice } from '@/lib/format';
import type { ChatMessage, OfferStatus } from '@/lib/types';

interface MessageBubbleProps {
  message: ChatMessage;
  mine: boolean;
  /** L'autre partie (pas l'auteur) peut répondre à une offre en attente. */
  canRespondToOffer: boolean;
  /** Qui doit répondre à une offre que j'ai faite : « du vendeur » ou « de l'acheteur ». */
  responderLabel?: string;
  onRespond: (messageId: string, answer: 'accepted' | 'rejected') => Promise<void>;
}

const OFFER_STATUS: Record<OfferStatus, { label: string; tone: 'warning' | 'success' | 'neutral' }> = {
  pending: { label: 'En attente', tone: 'warning' },
  accepted: { label: 'Acceptée', tone: 'success' },
  rejected: { label: 'Refusée', tone: 'neutral' },
  replaced: { label: 'Remplacée', tone: 'neutral' },
};

export function MessageBubble({ message, mine, canRespondToOffer, responderLabel = 'du vendeur', onRespond }: MessageBubbleProps) {
  const [answering, setAnswering] = useState<'accepted' | 'rejected' | null>(null);
  const time = formatMessageTime(message.created_at);

  // Messages du serveur (réponse à une offre, paiement reçu) : centrés, sans bulle
  if (message.type === 'system') {
    return (
      <View className="items-center px-6 py-2">
        <Text className="rounded-full bg-surface px-3 py-1.5 text-center text-xs text-muted">{message.content}</Text>
      </View>
    );
  }

  if (message.type === 'offer' && message.offer_status) {
    const status = OFFER_STATUS[message.offer_status];
    const respond = async (answer: 'accepted' | 'rejected') => {
      setAnswering(answer);
      try {
        await onRespond(message.id, answer);
      } finally {
        setAnswering(null);
      }
    };

    return (
      <View className={`px-4 py-1 ${mine ? 'items-end' : 'items-start'}`}>
        <View className="w-72 gap-3 rounded-2xl border border-brand/30 bg-brand-soft p-4" accessibilityLabel={`Offre de ${formatPrice(message.offer_amount ?? 0)}`}>
          <View className="flex-row items-center justify-between gap-2">
            <Text className="text-xs font-semibold uppercase text-brand">{mine ? 'Votre offre' : 'Offre reçue'}</Text>
            <Badge text={status.label} tone={status.tone} />
          </View>
          <Text className="text-3xl font-extrabold text-navy">{formatPrice(message.offer_amount ?? 0)}</Text>
          {message.content ? <Text className="text-sm text-ink">{message.content}</Text> : null}

          {message.offer_status === 'pending' && canRespondToOffer ? (
            <View className="flex-row gap-2">
              <View className="flex-1">
                <Button title="Refuser" size="sm" variant="secondary" accessibilityLabelOverride="Refuser l’offre" onPress={() => respond('rejected')} loading={answering === 'rejected'} disabled={answering !== null} />
              </View>
              <View className="flex-1">
                <Button title="Accepter" size="sm" accessibilityLabelOverride="Accepter l’offre" onPress={() => respond('accepted')} loading={answering === 'accepted'} disabled={answering !== null} />
              </View>
            </View>
          ) : null}
          {message.offer_status === 'pending' && mine ? (
            <Text className="text-xs text-muted">En attente de la réponse {responderLabel}.</Text>
          ) : null}
          <Text className="self-end text-xs text-muted">{time}</Text>
        </View>
      </View>
    );
  }

  return (
    <View className={`px-4 py-1 ${mine ? 'items-end' : 'items-start'}`}>
      <View className={`max-w-[80%] rounded-2xl px-4 py-2.5 ${mine ? 'rounded-br-md bg-brand' : 'rounded-bl-md bg-surface'}`}>
        <Text className={`text-base ${mine ? 'text-white' : 'text-ink'}`}>{message.content}</Text>
        <Text className={`mt-1 self-end text-xs ${mine ? 'text-white/70' : 'text-muted'}`}>{time}</Text>
      </View>
    </View>
  );
}
