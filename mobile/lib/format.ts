/** Formate un montant en FCFA : "8000.00" -> "8 000 FCFA". */
export function formatPrice(amount: string | number, currency = 'XOF'): string {
  const value = Math.round(Number(amount));
  const grouped = String(Math.abs(value)).replace(/\B(?=(\d{3})+(?!\d))/g, ' ');
  const sign = value < 0 ? '-' : '';
  return `${sign}${grouped} ${currency === 'XOF' ? 'FCFA' : currency}`;
}

export const CONDITION_LABELS = {
  new_with_tags: 'Neuf avec étiquette',
  like_new: 'Très bon état',
  good: 'Bon état',
  fair: 'État correct',
} as const;

/** Heure pour les messages du jour, « 28/11 » pour les plus anciens. */
export function formatMessageTime(iso: string, now: Date = new Date()): string {
  const date = new Date(iso);
  const pad = (n: number) => String(n).padStart(2, '0');
  const sameDay = date.toDateString() === now.toDateString();
  return sameDay ? `${pad(date.getHours())}:${pad(date.getMinutes())}` : `${pad(date.getDate())}/${pad(date.getMonth() + 1)}`;
}

/** Aperçu d'un message dans la liste des conversations. */
export function messagePreview(message: { type: string; content: string | null; offer_amount: string | null; sender_id: string } | null, viewerId: string): string {
  if (!message) return 'Nouvelle conversation';
  const mine = message.sender_id === viewerId && message.type !== 'system';
  const body =
    message.type === 'offer' ? `Offre : ${formatPrice(message.offer_amount ?? 0)}` : (message.content ?? '');
  return mine ? `Vous : ${body}` : body;
}

/** Offres suggérées : 90 %, 80 % et 70 % du prix, arrondies à la centaine (FCFA). */
export function suggestedOffers(price: string | number): number[] {
  const base = Number(price);
  return [0.9, 0.8, 0.7]
    .map((ratio) => Math.max(1, Math.round((base * ratio) / 100) * 100))
    .filter((amount, index, all) => amount < base && all.indexOf(amount) === index);
}

/** Offres maximum dans une négociation (3 allers-retours) : miroir de `offer_max_per_conversation` côté serveur. */
export const OFFER_ROUND_MAX = 6;

/** Offres possibles du vendeur : entre l'offre de l'acheteur et le prix demandé (milieu, puis environ un quart et trois quarts). */
export function suggestedOffersBetween(floor: number, ceiling: number): number[] {
  return [0.5, 0.25, 0.75]
    .map((ratio) => Math.round((floor + (ceiling - floor) * ratio) / 100) * 100)
    .filter((amount, index, all) => amount > floor && amount < ceiling && all.indexOf(amount) === index);
}

/** Incidents de paiement (resolution_note) suivis par l'administrateur. */
export const PAYMENT_ISSUE: Record<string, string> = {
  paystack_initialize_failed: 'Paystack n’a pas répondu à l’initialisation du paiement.',
  feexpay_initialize_failed: 'FeexPay n’a pas répondu à l’initialisation du paiement.',
  feexpay_payment_failed: 'Le paiement a été refusé (solde insuffisant, annulé sur le téléphone…).',
  amount_mismatch: 'Montant payé inattendu : remboursé automatiquement.',
  duplicate_payment: 'Double paiement : le second acheteur a été remboursé automatiquement.',
  paid_after_cancellation: 'Paiement reçu sur une commande déjà annulée : remboursé.',
  unknown_order: 'Paiement reçu sans commande connue : remboursé.',
};

export const ORDER_STATUS: Record<string, { label: string; tone: 'success' | 'warning' | 'neutral' | 'brand' }> = {
  pending_payment: { label: 'Paiement en attente', tone: 'warning' },
  paid_in_escrow: { label: 'Payée · à remettre', tone: 'brand' },
  shipped: { label: 'En cours de remise', tone: 'brand' },
  delivered: { label: 'Remise effectuée', tone: 'brand' },
  completed: { label: 'Terminée', tone: 'success' },
  disputed: { label: 'En litige', tone: 'warning' },
  refunded: { label: 'Remboursée', tone: 'neutral' },
  cancelled: { label: 'Annulée', tone: 'neutral' },
};

/** Une offre acceptée n'est valable que 24 h : même durée que le serveur (OFFER_VALIDITY_HOURS). */
export const OFFER_VALIDITY_HOURS = 24;

/** true tant que l'offre acceptée à `acceptedAt` est encore valable. */
export function isOfferStillValid(acceptedAt: string, now: Date = new Date()): boolean {
  return now.getTime() - new Date(acceptedAt).getTime() < OFFER_VALIDITY_HOURS * 3600 * 1000;
}

/** Badge compact : « 3 », « 99+ ». */
export function formatBadgeCount(count: number): string | undefined {
  if (count <= 0) return undefined;
  return count > 99 ? '99+' : String(count);
}

/** « 02/12 à 14:05 » */
export function formatDateTime(iso: string): string {
  const d = new Date(iso);
  const pad = (n: number) => String(n).padStart(2, '0');
  return `${pad(d.getDate())}/${pad(d.getMonth() + 1)} à ${pad(d.getHours())}:${pad(d.getMinutes())}`;
}

export const AUDIT_LABELS: Record<string, string> = {
  'order.refund': 'Remboursement',
  'report.resolved': 'Signalement traité',
  'report.dismissed': 'Signalement classé',
  'verification.approve': 'Vérification acceptée',
  'verification.reject': 'Vérification refusée',
  'verification.view_document': 'Pièce d’identité consultée',
  'order.release': 'Vente validée',
  'order.decline_cancellation': 'Annulation refusée',
  'order.unlock_pin': 'PIN débloqué',
  'user.block': 'Compte suspendu',
  'user.unblock': 'Compte réactivé',
  'withdrawal.pay': 'Retrait payé',
  'withdrawal.reject': 'Retrait refusé',
  'item.create': 'Article créé',
  'item.update': 'Article modifié',
  'item.remove': 'Article retiré',
  'collection.create': 'Collection créée',
  'collection.update': 'Collection modifiée',
  'collection.delete': 'Collection supprimée',
  'category.create': 'Catégorie créée',
  'category.update': 'Catégorie modifiée',
};

export const WITHDRAWAL_STATUS = {
  requested: { label: 'En attente', tone: 'warning' },
  paid: { label: 'Envoyé', tone: 'success' },
  rejected: { label: 'Refusé', tone: 'neutral' },
  cancelled: { label: 'Annulé', tone: 'neutral' },
} as const;
