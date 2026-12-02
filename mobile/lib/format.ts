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
