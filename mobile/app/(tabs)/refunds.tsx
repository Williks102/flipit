import { useLocalSearchParams } from 'expo-router';

import { AdminOrdersList, type OrderFilter } from '@/app/admin/orders/index';

/** Onglet administrateur : demandes d'annulation des vendeurs, remboursements échoués et historique. */
export default function RefundsTab() {
  const { filter } = useLocalSearchParams<{ filter?: OrderFilter }>();

  // key : le filtre demandé par une tuile du tableau de bord est pris en compte même si l'onglet est déjà monté
  return <AdminOrdersList key={filter ?? 'default'} filters={['cancellation', 'refund_failed', 'payment_issue', 'refunded']} initial={filter} title="Remboursements" />;
}
