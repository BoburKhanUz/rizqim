// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'customer_order_resource.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

CustomerOrderResource _$CustomerOrderResourceFromJson(
  Map<String, dynamic> json,
) => CustomerOrderResource(
  subtotal: json['subtotal'] as String,
  uuid: json['uuid'] as String,
  shortCode: json['short_code'] as String?,
  storeId: (json['store_id'] as num).toInt(),
  branchId: (json['branch_id'] as num?)?.toInt(),
  storeName: json['store_name'] as String,
  branchName: json['branch_name'] as String?,
  storePhone: json['store_phone'] as String?,
  status: OrderStatus.fromJson(json['status'] as String),
  paymentStatus: PaymentStatus.fromJson(json['payment_status'] as String),
  paymentMethod: json['payment_method'] as String,
  orderType: OrderType.fromJson(json['order_type'] as String),
  type: json['type'] as String,
  currency: json['currency'] as String,
  id: (json['id'] as num).toInt(),
  discount: json['discount'] as String,
  deliveryPrice: json['delivery_price'] as String,
  packagingAmount: json['packaging_amount'] as String,
  packagingLines: (json['packaging_lines'] as List<dynamic>)
      .map((e) => PackagingLines42.fromJson(e as Map<String, dynamic>))
      .toList(),
  totalPrice: json['total_price'] as String,
  notes: json['notes'] as String?,
  cancelReason: json['cancel_reason'] == null
      ? null
      : CancelReason.fromJson(json['cancel_reason'] as String?),
  cancelNote: json['cancel_note'] as String?,
  address: json['address'] as String?,
  shippingAddress: json['shipping_address'] == null
      ? null
      : ShippingAddress.fromJson(
          json['shipping_address'] as Map<String, dynamic>,
        ),
  queueNumber: (json['queue_number'] as num?)?.toInt(),
  deliveryCode: json['delivery_code'] as String?,
  pickupAt: json['pickup_at'] as String?,
  paymentExpiresAt: json['payment_expires_at'] as String?,
  canCancel: json['can_cancel'] as bool,
  createdAt: json['created_at'] as String?,
  updatedAt: json['updated_at'] as String?,
  items: (json['items'] as List<dynamic>)
      .map((e) => Items101.fromJson(e as Map<String, dynamic>))
      .toList(),
  seller: json['seller'] == null
      ? null
      : Seller.fromJson(json['seller'] as Map<String, dynamic>),
  receipts: (json['receipts'] as List<dynamic>)
      .map((e) => Receipts3.fromJson(e as Map<String, dynamic>))
      .toList(),
  refund: json['refund'] == null
      ? null
      : Refund2.fromJson(json['refund'] as Map<String, dynamic>),
  refundAmount: json['refund_amount'] as String?,
  refundDue: json['refund_due'] as String?,
  refundReturned: json['refund_returned'] as String?,
  pickupStatus: json['pickup_status'] as String?,
  fleet: json['fleet'] == null
      ? null
      : Fleet8.fromJson(json['fleet'] as Map<String, dynamic>),
);

Map<String, dynamic> _$CustomerOrderResourceToJson(
  CustomerOrderResource instance,
) => <String, dynamic>{
  'id': instance.id,
  'uuid': instance.uuid,
  'short_code': instance.shortCode,
  'store_id': instance.storeId,
  'branch_id': instance.branchId,
  'store_name': instance.storeName,
  'branch_name': instance.branchName,
  'store_phone': instance.storePhone,
  'status': instance.status,
  'payment_status': instance.paymentStatus,
  'payment_method': instance.paymentMethod,
  'order_type': instance.orderType,
  'type': instance.type,
  'currency': instance.currency,
  'subtotal': instance.subtotal,
  'discount': instance.discount,
  'delivery_price': instance.deliveryPrice,
  'packaging_amount': instance.packagingAmount,
  'packaging_lines': instance.packagingLines,
  'total_price': instance.totalPrice,
  'notes': instance.notes,
  'cancel_reason': instance.cancelReason,
  'cancel_note': instance.cancelNote,
  'address': instance.address,
  'shipping_address': instance.shippingAddress,
  'queue_number': instance.queueNumber,
  'pickup_status': instance.pickupStatus,
  'pickup_at': instance.pickupAt,
  'payment_expires_at': instance.paymentExpiresAt,
  'can_cancel': instance.canCancel,
  'created_at': instance.createdAt,
  'updated_at': instance.updatedAt,
  'items': instance.items,
  'seller': instance.seller,
  'receipts': instance.receipts,
  'refund': instance.refund,
  'refund_amount': instance.refundAmount,
  'refund_due': instance.refundDue,
  'refund_returned': instance.refundReturned,
  'delivery_code': instance.deliveryCode,
  'fleet': instance.fleet,
};
