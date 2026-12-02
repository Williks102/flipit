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
export type OfferStatus = 'pending' | 'accepted' | 'rejected';

export interface ChatMessage {
  id: string;
  conversation_id: string;
  sender_id: string;
  type: MessageType;
  content: string | null;
  offer_amount: string | null;
  offer_status: OfferStatus | null;
  created_at: string;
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
}

export type OrderStatus =
  | 'pending_payment'
  | 'paid_in_escrow'
  | 'shipped'
  | 'delivered'
  | 'completed'
  | 'disputed'
  | 'refunded';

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
  paystack_reference: string | null;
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
}
