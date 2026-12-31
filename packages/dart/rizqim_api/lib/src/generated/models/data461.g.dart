// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data461.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data461 _$Data461FromJson(Map<String, dynamic> json) => Data461(
  orderUuid: json['order_uuid'] as String,
  shortCode: json['short_code'] as String?,
  amount: json['amount'] as String,
  orderTotal: json['order_total'] as String,
  orderType: json['order_type'] as String,
  customerName: json['customer_name'] as String?,
  decidedAt: json['decided_at'] as String?,
  billRefund: json['bill_refund'] as bool?,
);

Map<String, dynamic> _$Data461ToJson(Data461 instance) => <String, dynamic>{
  'order_uuid': instance.orderUuid,
  'short_code': instance.shortCode,
  'amount': instance.amount,
  'order_total': instance.orderTotal,
  'order_type': instance.orderType,
  'customer_name': instance.customerName,
  'decided_at': instance.decidedAt,
  'bill_refund': instance.billRefund,
};
