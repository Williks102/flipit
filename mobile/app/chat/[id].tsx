import { Ionicons } from '@expo/vector-icons';
import { useQueryClient } from '@tanstack/react-query';
import { Image } from 'expo-image';
import { router, Stack, useLocalSearchParams } from 'expo-router';
import { useEffect, useRef, useState } from 'react';
import { FlatList, KeyboardAvoidingView, Platform, Pressable, Text, TextInput, View } from 'react-native';

import { MessageBubble } from '@/components/chat/MessageBubble';
import { OfferSheet } from '@/components/chat/OfferSheet';
import { Badge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { ErrorState } from '@/components/ui/ErrorState';
import { LoadingView } from '@/components/ui/LoadingView';
import { useAuth } from '@/hooks/useAuth';
import { useChatMessages } from '@/hooks/useChatMessages';
import { CONVERSATIONS_KEY, useConversation } from '@/hooks/useConversations';
import { UNREAD_KEY } from '@/hooks/useUnreadCount';
import { useToast } from '@/hooks/useToast';
import { OFFER_ROUND_MAX, formatPrice, isOfferStillValid } from '@/lib/format';
import { colors } from '@/lib/theme';
import { ApiError } from '@/services/api';
import { chatService } from '@/services/chat';

const ITEM_STATUS = {
  available: { label: 'Disponible', tone: 'success' },
  reserved: { label: 'Réservé', tone: 'warning' },
  sold: { label: 'Vendu', tone: 'neutral' },
} as const;

export default function ChatScreen() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const { user } = useAuth();
  const toast = useToast();
  const queryClient = useQueryClient();

  const conversationQuery = useConversation(id);
  const conversation = conversationQuery.data;

  // Chaque nouveau message met à jour la liste des conversations et l'état de l'article
  const chat = useChatMessages(id, () => {
    void queryClient.invalidateQueries({ queryKey: CONVERSATIONS_KEY });
    void queryClient.invalidateQueries({ queryKey: ['conversation', id] });
  });

  // Conversation lue : à l'ouverture, puis à chaque message de l'autre qui arrive pendant qu'on la regarde.
  // Sans cela, la pastille de l'onglet Messages ne disparaîtrait jamais.
  const lastMessageId = chat.messages[chat.messages.length - 1]?.id;
  const markedUpTo = useRef<string | null>(null);
  useEffect(() => {
    if (!id || chat.status !== 'ready' || markedUpTo.current === (lastMessageId ?? 'none')) return;
    markedUpTo.current = lastMessageId ?? 'none';
    void chatService
      .markRead(id)
      .then(() => {
        void queryClient.invalidateQueries({ queryKey: UNREAD_KEY });
        void queryClient.invalidateQueries({ queryKey: CONVERSATIONS_KEY });
      })
      .catch(() => {
        markedUpTo.current = null; // échec réseau : on réessaiera au prochain message
      });
  }, [id, chat.status, lastMessageId, queryClient]);

  const [text, setText] = useState('');
  const [sending, setSending] = useState(false);
  const [offerOpen, setOfferOpen] = useState(false);

  if (conversationQuery.isLoading) return <LoadingView />;
  if (conversationQuery.isError || !conversation) {
    return (
      <View className="flex-1 bg-white">
        <Stack.Screen options={{ title: '' }} />
        <ErrorState message={conversationQuery.error?.message ?? 'Conversation introuvable.'} onRetry={() => void conversationQuery.refetch()} />
      </View>
    );
  }

  const { item, other_user: other, role } = conversation;
  const isBuyer = role === 'buyer';
  const hasPendingOffer = chat.messages.some((m) => m.type === 'offer' && m.offer_status === 'pending');
  // Dernière offre échangée : elle décide qui peut en refaire une (une offre remplace celle en attente de l'autre partie)
  const lastOffer = [...chat.messages].reverse().find((m) => m.type === 'offer');
  const lastIsMine = lastOffer?.sender_id === user?.id;
  // Négociation en cours : les offres échangées depuis le dernier accord (le serveur applique le même plafond)
  const offersThisRound = (() => {
    const offers = chat.messages.filter((m) => m.type === 'offer');
    const lastAccepted = offers.map((m) => m.offer_status).lastIndexOf('accepted');
    return offers.length - (lastAccepted + 1);
  })();
  const canMakeOffer =
    item.status === 'available' &&
    offersThisRound < OFFER_ROUND_MAX &&
    (isBuyer
      ? !(lastOffer?.offer_status === 'pending' && lastIsMine)
      : !!lastOffer && !lastIsMine && (lastOffer.offer_status === 'pending' || lastOffer.offer_status === 'rejected'));
  // Plancher/plafond de la nouvelle offre : le vendeur doit dépasser l'offre de l'acheteur, l'acheteur rester sous celle du vendeur
  const offerFloor = !isBuyer && lastOffer ? Number(lastOffer.offer_amount ?? 0) : undefined;
  const offerCeiling = isBuyer && lastOffer && !lastIsMine && lastOffer.offer_status === 'pending' ? Number(lastOffer.offer_amount ?? 0) : undefined;
  // Dernière offre acceptée : l'acheteur peut acheter à ce prix (le serveur l'applique au paiement)
  const acceptedOffer = [...chat.messages].reverse().find((m) => m.type === 'offer' && m.offer_status === 'accepted');
  // Une offre acceptée n'est valable que 24 h après la réponse du vendeur : au-delà, le prix affiché s'applique
  const canBuyAtOffer =
    isBuyer && item.status === 'available' && !!acceptedOffer && !hasPendingOffer && isOfferStillValid(acceptedOffer.updated_at);
  const status = ITEM_STATUS[item.status];

  async function sendText() {
    const content = text.trim();
    if (!content || sending) return;
    setSending(true);
    try {
      await chat.send({ content });
      setText('');
    } catch (error) {
      toast.show({ message: error instanceof ApiError ? error.message : 'Message non envoyé. Réessayez.', icon: 'alert-circle', iconColor: '#f87171' });
    } finally {
      setSending(false);
    }
  }

  async function answer(messageId: string, decision: 'accepted' | 'rejected') {
    try {
      await chat.respondToOffer(messageId, decision);
    } catch (error) {
      toast.show({ message: error instanceof ApiError ? error.message : 'Réponse non envoyée. Réessayez.', icon: 'alert-circle', iconColor: '#f87171' });
    }
  }

  return (
    <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : undefined} keyboardVerticalOffset={90} className="flex-1 bg-white">
      <Stack.Screen options={{ title: other.full_name }} />

      <Pressable
        accessibilityRole="button"
        accessibilityLabel={`Voir l’article ${item.title}`}
        onPress={() => router.push({ pathname: '/item/[id]', params: { id: item.id } })}
        className="flex-row items-center gap-3 border-b border-line bg-white px-4 py-3 active:bg-surface">
        {item.thumb_url ? <Image source={{ uri: item.thumb_url }} contentFit="cover" style={{ width: 44, height: 55, borderRadius: 8 }} /> : null}
        <View className="flex-1 gap-1">
          <Text className="text-base font-semibold text-ink" numberOfLines={1}>
            {item.title}
          </Text>
          <View className="flex-row items-center gap-2">
            <Text className="text-base font-extrabold text-brand">{formatPrice(item.price, item.currency)}</Text>
            <Badge text={status.label} tone={status.tone} />
          </View>
        </View>
        <Ionicons name="chevron-forward" size={18} color={colors.muted} />
      </Pressable>

      {chat.status === 'loading' ? (
        <LoadingView />
      ) : chat.status === 'error' ? (
        <ErrorState message={chat.errorMessage ?? 'Impossible de charger la conversation.'} onRetry={() => void chat.retry()} />
      ) : (
        <FlatList
          // liste inversée : le message le plus récent est en bas et la position de lecture est conservée
          inverted
          data={[...chat.messages].reverse()}
          keyExtractor={(message) => message.id}
          contentContainerClassName="py-3"
          renderItem={({ item: message }) => (
            <MessageBubble message={message} mine={message.sender_id === user?.id} canRespondToOffer={message.sender_id !== user?.id} responderLabel={isBuyer ? 'du vendeur' : 'de l’acheteur'} onRespond={answer} />
          )}
          ListFooterComponent={
            chat.messages.length === 0 ? (
              <Text className="px-8 py-10 text-center text-sm text-muted">
                {isBuyer
                  ? `Dites bonjour à ${other.full_name} ou proposez un prix.`
                  : `${other.full_name} souhaite acheter votre article. Répondez-lui ici.`}
              </Text>
            ) : undefined
          }
        />
      )}

      {canBuyAtOffer && acceptedOffer ? (
        <View className="mx-4 mb-2 flex-row items-center gap-3 rounded-2xl bg-green-50 p-3">
          <View className="flex-1">
            <Text className="text-xs font-semibold uppercase text-green-700">Offre acceptée · valable 24 h</Text>
            <Text className="text-lg font-extrabold text-navy">{formatPrice(acceptedOffer.offer_amount ?? 0, item.currency)}</Text>
          </View>
          <View className="w-40">
            <Button title="Acheter à ce prix" size="sm" icon="bag-handle-outline" onPress={() => router.push({ pathname: '/checkout/[itemId]', params: { itemId: item.id } })} />
          </View>
        </View>
      ) : null}

      {canMakeOffer ? (
        <View className="flex-row px-4 pb-2">
          <View className="w-48">
            <Button title="Faire une offre" icon="pricetag-outline" size="sm" variant="secondary" onPress={() => setOfferOpen(true)} />
          </View>
        </View>
      ) : null}

      <View className="flex-row items-end gap-2 border-t border-line bg-white px-3 py-2">
        <TextInput
          accessibilityLabel="Votre message"
          value={text}
          onChangeText={setText}
          placeholder="Écrivez un message…"
          placeholderTextColor={colors.muted}
          multiline
          maxLength={2000}
          className="max-h-28 min-h-11 flex-1 rounded-2xl border border-line bg-surface px-4 py-2.5 text-base text-ink"
        />
        <Pressable
          accessibilityRole="button"
          accessibilityLabel="Envoyer"
          accessibilityState={{ disabled: !text.trim() || sending }}
          disabled={!text.trim() || sending}
          onPress={sendText}
          className={`h-11 w-11 items-center justify-center rounded-full bg-brand active:bg-brand-dark ${!text.trim() || sending ? 'opacity-40' : ''}`}>
          <Ionicons name="send" size={20} color={colors.white} />
        </Pressable>
      </View>

      <OfferSheet
        visible={offerOpen}
        itemTitle={item.title}
        price={item.price}
        currency={item.currency}
        floor={offerFloor}
        ceiling={offerCeiling}
        hint={
          offerFloor !== undefined
            ? `Offre de l’acheteur : ${formatPrice(offerFloor, item.currency)}`
            : offerCeiling !== undefined
              ? `Offre du vendeur : ${formatPrice(offerCeiling, item.currency)}`
              : undefined
        }
        onClose={() => setOfferOpen(false)}
        onSubmit={async (amount) => {
          await chat.send({ type: 'offer', offer_amount: amount });
          setOfferOpen(false);
        }}
      />
    </KeyboardAvoidingView>
  );
}
