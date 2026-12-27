import type { Product } from '../types';

// A fake POST /orders/preview for the cart tests: it prices the lines of the request at the test's own menu (the variant
// price plus the chosen modifiers, times the quantity), adds the delivery fee for a delivery, the packaging lines and
// takes the discount off, as the server does. The total is never computed by the cart itself.

export interface FakePreviewOptions {
  // The menu the server prices the cart at
  products: () => Product[];
  // What delivery costs (a pickup is never charged it)
  deliveryPrice?: () => number | Promise<number>;
  packaging?: () => Array<{ name: string; quantity: number; amount: number }>;
  // The promo code's discount for the request (0 without a code)
  discount?: (body: PreviewBody, subtotal: number) => number;
}

export interface PreviewBody {
  store_id: number;
  type: 'delivery' | 'pickup';
  branch_id: number | null;
  promo_code: string | null;
  items: Array<{ variant_id: string; quantity: number; modifiers?: Array<{ id: string; quantity?: number }> }>;
}

const money = (value: number) => value.toFixed(2);

export function fakePreview(options: FakePreviewOptions) {
  return async (_url: string, body: PreviewBody) => {
    const products = options.products();
    const subtotal = body.items.reduce((sum, item) => {
      const product = products.find((candidate) => candidate.variants?.some((variant) => variant.uuid === item.variant_id));
      const variant = product?.variants?.find((candidate) => candidate.uuid === item.variant_id);
      const modifiers = (item.modifiers ?? []).reduce((extra, chosen) => {
        const modifier = product?.modifier_groups?.flatMap((group) => group.modifiers).find((candidate) => candidate.uuid === chosen.id);
        return extra + Number(modifier?.price_delta ?? 0) * (chosen.quantity ?? 1);
      }, 0);
      return sum + Math.round((Number(variant?.price ?? 0) + modifiers) * item.quantity);
    }, 0);
    const delivery = body.type === 'delivery' ? await (options.deliveryPrice?.() ?? 0) : 0;
    const packaging = options.packaging?.() ?? [];
    const packagingAmount = packaging.reduce((sum, line) => sum + line.amount, 0);
    const discount = options.discount?.(body, subtotal) ?? 0;

    return {
      data: {
        success: true,
        data: {
          subtotal: money(subtotal),
          discount: money(discount),
          delivery_price: money(delivery),
          packaging_amount: money(packagingAmount),
          packaging_lines: packaging.map((line) => ({ name: line.name, quantity: line.quantity, unit: 'dona', unit_price: money(line.amount / line.quantity), amount: money(line.amount) })),
          total: money(Math.max(0, subtotal - discount + delivery) + packagingAmount),
          branch_id: body.branch_id ?? 5,
          min_order_amount: '0.00',
          meets_min_order: true,
        },
      },
    };
  };
}
