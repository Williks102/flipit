/** Types de l'API Flipit (voir backend/README et SPEC.md). Les montants arrivent en chaînes décimales. */

export interface User {
  id: string;
  full_name: string;
  email: string;
  phone: string;
  avatar_url: string | null;
  city: string;
  commune: string | null;
  rating: string;
  reviews_count: number;
  wallet_balance: string;
  /** Administrateur : donne accès à l'écran Administration (le serveur re-vérifie à chaque requête). */
  is_admin: boolean;
  /** Badge « vendeur vérifié » (pièce d'identité contrôlée par l'équipe). */
  is_verified: boolean;
  verification_status: 'none' | 'pending' | 'approved' | 'rejected';
}

export interface AuthResponse {
  user: User;
  token: string;
}

export interface FeaturedCollection {
  id: number;
  title: string;
  subtitle: string | null;
  slug: string;
  banner_image_url: string;
  theme_color: string;
}

export interface Category {
  id: number;
  name: string;
  slug: string;
  cover_image_url: string | null;
  available_count: number;
  children?: Category[];
}

export interface ExploreResponse {
  featured_collections: FeaturedCollection[];
  categories: Category[];
}

export interface ItemImage {
  public_id: string;
  thumb_url: string;
  full_url: string;
}

export interface SellerSummary {
  id: string;
  full_name: string;
  rating: string;
  city: string;
  commune: string | null;
  avatar_url: string | null;
  reviews_count?: number;
  is_verified?: boolean;
}

export type ItemCondition = 'new_with_tags' | 'like_new' | 'good' | 'fair';
export type ItemStatus = 'available' | 'reserved' | 'sold';

export interface Item {
  id: string;
  title: string;
  description: string | null;
  price: string;
  currency: string;
  condition: ItemCondition;
  size: string | null;
  brand: string | null;
  city: string;
  commune: string | null;
  status: ItemStatus;
  tags: string[];
  images: ItemImage[];
  likes_count: number;
  category_id: number;
  created_at: string;
  is_similar: boolean;
  seller?: SellerSummary;
}

export interface FeedResponse {
  data: Item[];
  /** true quand moins de 5 articles correspondent aux filtres (le lot est complété par des articles similaires). */
  is_exhausted: boolean;
}

export interface FeedFilters {
  collection_slug?: string;
  category_slug?: string;
}

export type MessageType = 'text' | 'offer' | 'system';
export type OfferStatus = 'pending' | 'accepted' | 'rejected' | 'replaced';

export interface ChatMessage {
  id: string;
  conversation_id: string;
  sender_id: string;
  type: MessageType;
  content: string | null;
  offer_amount: string | null;
  offer_status: OfferStatus | null;
  created_at: string;
  /** Pour une offre : date de la réponse du vendeur. */
  updated_at: string;
}

export interface ConversationSummary {
  id: string;
  item: {
    id: string;
    title: string;
    price: string;
    currency: string;
    status: ItemStatus;
    thumb_url: string | null;
  };
  /** Rôle de l'utilisateur dans CETTE conversation : acheteur ou vendeur de l'article. */
  role: 'buyer' | 'seller';
  other_user: { id: string; full_name: string; avatar_url: string | null };
  last_message: ChatMessage | null;
  last_message_at: string;
  /** Messages de l'autre participant que l'utilisateur n'a pas encore lus. */
  unread_count: number;
}

export type OrderStatus =
  | 'pending_payment'
  | 'paid_in_escrow'
  | 'shipped'
  | 'delivered'
  | 'completed'
  | 'disputed'
  | 'refunded'
  | 'cancelled';

export interface Order {
  id: string;
  /** Rôle de l'utilisateur dans CETTE commande. */
  role: 'buyer' | 'seller';
  status: OrderStatus;
  /** L'autre partie : le vendeur pour l'acheteur, l'acheteur pour le vendeur. */
  counterpart: { id: string; full_name: string; avatar_url: string | null } | null;
  item: { id: string; title: string; thumb_url: string | null };
  item_price: string;
  buyer_protection_fee: string;
  delivery_fee: string;
  total_paid: string;
  currency: string;
  /** Visible par l'acheteur uniquement, tant que la commande n'est pas terminée. */
  delivery_pin: string | null;
  payment_provider?: 'paystack' | 'feexpay';
  paystack_reference: string | null;
  /** Motif du litige ouvert par l'acheteur ou le vendeur. */
  dispute_reason: string | null;
  resolution_note: string | null;
  /** Demande d'annulation du vendeur, en attente de la décision de l'équipe. */
  cancellation_requested_at: string | null;
  cancellation_reason: string | null;
  /** Avis déjà donné par l'utilisateur sur cette vente (null = pas encore). */
  my_review?: { rating: number; comment: string | null } | null;
  created_at: string;
  completed_at: string | null;
}

/** Aperçu du prix avant paiement : exactement ce que le paiement facturera. */
export interface Quote {
  item_id: string;
  item_price: number;
  buyer_protection_fee: number;
  delivery_fee: number;
  total: number;
  currency: string;
  list_price: number;
  /** true quand le prix est celui d'une offre acceptée, inférieur au prix affiché. */
  negotiated: boolean;
  /** Moyens de paiement proposés par le serveur (le premier est celui par défaut). */
  payment_methods: PaymentMethod[];
}

export interface PaymentMethod {
  provider: 'paystack' | 'feexpay';
  label: string;
  /** FeexPay : réseaux Mobile Money acceptés. */
  networks?: { value: string; label: string }[];
}

export interface CheckoutResult {
  data: Order;
  provider: 'paystack' | 'feexpay';
  /** Paystack : page de paiement à ouvrir. FeexPay : null (le client valide sur son téléphone). */
  authorization_url: string | null;
  payment: { status: 'pending'; network: string; network_label: string; payment_url: string | null } | null;
  reference: string;
}

// ---------- Administration ----------

export interface AdminStats {
  users: { total: number; new_last_7_days: number; blocked: number };
  items: { available: number; reserved: number; sold: number };
  orders: Record<OrderStatus, number>;
  money: { currency: string; in_escrow: number; sales_volume: number; platform_fees: number; sellers_wallets: number };
  attention: { disputed_orders: number; stuck_orders: number; cancellation_requests: number; failed_refunds: number; payment_issues: number; pending_withdrawals: number; open_reports: number; pending_verifications: number; stuck_after_days: number };
}

export interface AdminParty {
  id: string;
  full_name: string;
  email: string;
  phone: string;
}

export interface AdminOrder {
  id: string;
  status: OrderStatus;
  is_stuck: boolean;
  item: { id: string; title: string; thumb_url: string | null };
  buyer: AdminParty | null;
  seller: AdminParty | null;
  item_price: string;
  buyer_protection_fee: string;
  total_paid: string;
  currency: string;
  paystack_reference: string | null;
  dispute_reason: string | null;
  disputed_at: string | null;
  resolution_note: string | null;
  cancellation_requested_at: string | null;
  cancellation_reason: string | null;
  /** Issue du transfert de remboursement FeexPay : pending, successful ou failed. */
  refund_status: 'pending' | 'successful' | 'failed' | null;
  /** Montant réellement remboursé (inférieur au total si l'admin a déduit des frais). */
  refunded_amount?: string | null;
  pin_locked: boolean;
  created_at: string;
  completed_at: string | null;
}

export interface AdminUser {
  id: string;
  full_name: string;
  email: string;
  phone: string;
  city: string;
  commune: string | null;
  rating: string;
  wallet_balance: string;
  is_admin: boolean;
  blocked_at: string | null;
  items_count: number | null;
  created_at: string;
}

export interface AdminItem {
  id: string;
  title: string;
  price: string;
  currency: string;
  status: ItemStatus;
  city: string;
  thumb_url: string | null;
  seller: { id: string; full_name: string; email: string } | null;
  created_at: string;
}

export interface AdminCollection {
  id: number;
  title: string;
  subtitle: string | null;
  slug: string;
  banner_image_url: string;
  theme_color: string;
  filter_rules: { category_ids?: number[]; max_price?: number; tags?: string[]; conditions?: ItemCondition[] };
  is_featured: boolean;
  expires_at: string | null;
  sort_order: number;
  is_expired: boolean;
}

export interface AdminCategory {
  id: number;
  parent_id: number | null;
  name: string;
  slug: string;
  cover_image_url: string | null;
  sort_order: number;
  is_active: boolean;
  items_count: number;
}

export interface AuditEntry {
  id: string;
  admin: string | null;
  action: string;
  target_type: string;
  target_id: string;
  details: Record<string, unknown> | null;
  created_at: string;
}

export interface Page<T> {
  data: T[];
  meta: { current_page: number; last_page: number; total: number };
}

export type WithdrawalStatus = 'requested' | 'paid' | 'rejected' | 'cancelled';

export interface Withdrawal {
  id: string;
  amount: string;
  currency: string;
  method: string;
  method_label: string;
  phone: string;
  status: WithdrawalStatus;
  reference: string | null;
  note: string | null;
  created_at: string;
  processed_at: string | null;
}

export interface WithdrawalsResponse {
  data: Withdrawal[];
  meta: { balance: string; min_withdrawal: number; currency: string; methods: { value: string; label: string }[] };
}

export interface AdminWithdrawal extends Withdrawal {
  user: { id: string; full_name: string; email: string; phone: string } | null;
}

// ---------- Confiance & conformité ----------

export type ReportReason = 'scam' | 'fake' | 'prohibited' | 'inappropriate' | 'harassment' | 'other';

export interface PublicReview {
  id: string;
  rating: number;
  comment: string | null;
  created_at: string;
  reviewer: { full_name: string | null; avatar_url: string | null };
}

export interface PublicProfile {
  user: { id: string; full_name: string; avatar_url: string | null; city: string; rating: string; reviews_count: number; is_verified: boolean; member_since: string };
  reviews: PublicReview[];
}

export interface AdminReport {
  id: string;
  status: 'open' | 'resolved' | 'dismissed';
  target_type: 'item' | 'user';
  target: { id: string; label: string; owner_id: string; owner_name: string | null } | null;
  reason: ReportReason;
  reason_label: string;
  details: string | null;
  reporter: { id: string; full_name: string; email: string } | null;
  handled_note: string | null;
  created_at: string;
}

export interface AdminVerification {
  id: string;
  full_name: string;
  email: string;
  phone: string;
  verification_status: 'pending' | 'approved' | 'rejected';
  verification_submitted_at: string | null;
}
