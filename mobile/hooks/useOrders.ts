import { useQuery } from '@tanstack/react-query';

import type { Order } from '@/lib/types';
import { ordersService } from '@/services/orders';

export const ORDERS_KEY = ['orders'] as const;

/** Mes commandes (achats et ventes), rechargées à chaque affichage de l'écran. */
export function useOrders(role?: 'buyer' | 'seller') {
  return useQuery({
    queryKey: [...ORDERS_KEY, role ?? 'all'],
    queryFn: () => ordersService.list(role),
    refetchOnMount: 'always',
  });
}

const AWAITING_HANDOVER = ['paid_in_escrow', 'shipped', 'delivered'];

/**
 * Une commande, actualisée tant qu'elle évolue :
 * - paiement « en attente » : toutes les 3 secondes (c'est le webhook Paystack, et non le retour du
 *   navigateur, qui confirme le paiement) ;
 * - payée, en attente de remise : toutes les 8 secondes, pour que l'acheteur voie la vente se terminer
 *   quand le vendeur saisit le code PIN.
 */
export function useOrder(id: string | undefined) {
  return useQuery({
    queryKey: [...ORDERS_KEY, 'detail', id],
    queryFn: ({ signal }) => ordersService.get(id as string, signal),
    enabled: !!id,
    refetchOnMount: 'always',
    refetchInterval: (query) => {
      const status = (query.state.data as Order | undefined)?.status;
      if (status === 'pending_payment') return 3000;
      return status && AWAITING_HANDOVER.includes(status) ? 8000 : false;
    },
  });
}
