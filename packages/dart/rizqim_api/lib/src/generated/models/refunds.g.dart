// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'refunds.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Refunds _$RefundsFromJson(Map<String, dynamic> json) => Refunds(
  basis: json['basis'] as String,
  refundedOrdersBasis: json['refunded_orders_basis'] as String,
  refundedOrders: (json['refunded_orders'] as num).toInt(),
  partialCount: (json['partial_count'] as num).toInt(),
  partialAmount: json['partial_amount'] as String,
);

Map<String, dynamic> _$RefundsToJson(Refunds instance) => <String, dynamic>{
  'basis': instance.basis,
  'refunded_orders_basis': instance.refundedOrdersBasis,
  'refunded_orders': instance.refundedOrders,
  'partial_count': instance.partialCount,
  'partial_amount': instance.partialAmount,
};
