// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data560.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data560 _$Data560FromJson(Map<String, dynamic> json) => Data560(
  serviceChargeAmount: json['service_charge_amount'] as String,
  shortCode: json['short_code'] as String?,
  status: json['status'] as String,
  statusLabel: json['status_label'] as String,
  type: json['type'] as String,
  channel: json['channel'] as String,
  storeId: (json['store_id'] as num).toInt(),
  branchId: (json['branch_id'] as num?)?.toInt(),
  branchName: json['branch_name'] as String?,
  paymentMethod: json['payment_method'] as String,
  paymentStatus: json['payment_status'] as String,
  awaitsPayment: json['awaits_payment'] as bool,
  pickup: json['pickup'] == null
      ? null
      : Pickup50.fromJson(json['pickup'] as Map<String, dynamic>),
  subtotal: json['subtotal'] as String,
  discount: json['discount'] as String,
  deliveryPrice: json['delivery_price'] as String,
  uuid: json['uuid'] as String,
  placeFeeAmount: json['place_fee_amount'] as String,
  packagingAmount: json['packaging_amount'] as String,
  totalPrice: json['total_price'] as String,
  notes: json['notes'] as String?,
  guestsCount: (json['guests_count'] as num?)?.toInt(),
  hallRef: json['hall_ref'] as String?,
  tableRef: json['table_ref'] as String?,
  cancelReason: json['cancel_reason'] as String?,
  cancelNote: json['cancel_note'] as String?,
  customer: json['customer'] == null
      ? null
      : Customer13.fromJson(json['customer'] as Map<String, dynamic>),
  delivery: json['delivery'] == null
      ? null
      : Delivery11.fromJson(json['delivery'] as Map<String, dynamic>),
  tillRefundDue: json['till_refund_due'] as String?,
  courier: json['courier'] == null
      ? null
      : Courier17.fromJson(json['courier'] as Map<String, dynamic>),
  canMarkCashRefunded: json['can_mark_cash_refunded'] as bool,
  itemsTotal: (json['items_total'] as num).toInt(),
  refundDue: json['refund_due'] as String?,
  items: (json['items'] as List<dynamic>)
      .map((e) => Items103.fromJson(e as Map<String, dynamic>))
      .toList(),
  createdAt: json['created_at'] as String?,
  updatedAt: json['updated_at'] as String?,
  acceptedAt: json['accepted_at'] as String?,
  preparingAt: json['preparing_at'] as String?,
  readyAt: json['ready_at'] as String?,
  closedAt: json['closed_at'] as String?,
  waitingSeconds: (json['waiting_seconds'] as num).toInt(),
  refundReturned: json['refund_returned'] as bool?,
  statusHistory: (json['status_history'] as List<dynamic>)
      .map((e) => StatusHistory2.fromJson(e as Map<String, dynamic>))
      .toList(),
  refundBy: json['refund_by'] as String?,
  itemsReady: (json['items_ready'] as num).toInt(),
  nextStatuses: (json['next_statuses'] as List<dynamic>?)
      ?.map((e) => e as String)
      .toList(),
  fleet: json['fleet'] == null
      ? null
      : Fleet6.fromJson(json['fleet'] as Map<String, dynamic>),
  canSendOut: json['can_send_out'] as bool?,
  acceptedBy: json['accepted_by'] == null
      ? null
      : AcceptedBy2.fromJson(json['accepted_by'] as Map<String, dynamic>),
  tillUnpaid: json['till_unpaid'] as bool?,
);

Map<String, dynamic> _$Data560ToJson(Data560 instance) => <String, dynamic>{
  'uuid': instance.uuid,
  'short_code': instance.shortCode,
  'status': instance.status,
  'status_label': instance.statusLabel,
  'type': instance.type,
  'channel': instance.channel,
  'store_id': instance.storeId,
  'branch_id': instance.branchId,
  'branch_name': instance.branchName,
  'payment_method': instance.paymentMethod,
  'payment_status': instance.paymentStatus,
  'awaits_payment': instance.awaitsPayment,
  'pickup': instance.pickup,
  'subtotal': instance.subtotal,
  'discount': instance.discount,
  'delivery_price': instance.deliveryPrice,
  'service_charge_amount': instance.serviceChargeAmount,
  'place_fee_amount': instance.placeFeeAmount,
  'packaging_amount': instance.packagingAmount,
  'total_price': instance.totalPrice,
  'notes': instance.notes,
  'guests_count': instance.guestsCount,
  'hall_ref': instance.hallRef,
  'table_ref': instance.tableRef,
  'cancel_reason': instance.cancelReason,
  'cancel_note': instance.cancelNote,
  'customer': instance.customer,
  'delivery': instance.delivery,
  'can_send_out': instance.canSendOut,
  'courier': instance.courier,
  'fleet': instance.fleet,
  'items_total': instance.itemsTotal,
  'items_ready': instance.itemsReady,
  'items': instance.items,
  'created_at': instance.createdAt,
  'updated_at': instance.updatedAt,
  'accepted_at': instance.acceptedAt,
  'preparing_at': instance.preparingAt,
  'ready_at': instance.readyAt,
  'closed_at': instance.closedAt,
  'waiting_seconds': instance.waitingSeconds,
  'till_unpaid': instance.tillUnpaid,
  'status_history': instance.statusHistory,
  'refund_by': instance.refundBy,
  'refund_returned': instance.refundReturned,
  'refund_due': instance.refundDue,
  'can_mark_cash_refunded': instance.canMarkCashRefunded,
  'till_refund_due': instance.tillRefundDue,
  'accepted_by': instance.acceptedBy,
  'next_statuses': instance.nextStatuses,
};
