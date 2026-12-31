// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data474.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data474 _$Data474FromJson(Map<String, dynamic> json) => Data474(
  orderUuid: json['order_uuid'] as String,
  shortCode: json['short_code'] as String?,
  amount: json['amount'] as String,
  orderTotal: json['order_total'] as String,
  orderType: json['order_type'] as String,
  customerName: json['customer_name'] as String?,
  decidedAt: json['decided_at'] as String?,
  billRefund: json['bill_refund'] as bool?,
);

Map<String, dynamic> _$Data474ToJson(Data474 instance) => <String, dynamic>{
  'order_uuid': instance.orderUuid,
  'short_code': instance.shortCode,
  'amount': instance.amount,
  'order_total': instance.orderTotal,
  'order_type': instance.orderType,
  'customer_name': instance.customerName,
  'decided_at': instance.decidedAt,
  'bill_refund': instance.billRefund,
};
