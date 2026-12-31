import { useQuery } from '@tanstack/react-query';
import { fetchActiveOrders, ordersKeys, type ActiveOrders } from './useOrders';

const onTheWay = ({ orders }: ActiveOrders) => orders.some((order) => order.status === 'on_the_way' || order.status === 'delivery');

// Whether one of the customer's orders is with the courier, as far as the app has read already (the orders page and the
// socket keep that list): it never asks the server itself.
export function useOrderOnTheWay(): boolean {
  const { data } = useQuery({ queryKey: ordersKeys.active('customer'), queryFn: fetchActiveOrders, enabled: false, select: onTheWay });
  return data ?? false;
}
