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
