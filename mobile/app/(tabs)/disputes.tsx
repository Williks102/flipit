import { AdminOrdersList } from '@/app/admin/orders/index';

/** Onglet administrateur : commandes en litige, à trancher. */
export default function DisputesTab() {
  return <AdminOrdersList filters={['disputed']} title="Litiges" />;
}
