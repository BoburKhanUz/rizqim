// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'entries2.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Entries2 _$Entries2FromJson(Map<String, dynamic> json) => Entries2(
  uuid: json['uuid'] as String,
  type: CashEntryType.fromJson(json['type'] as String),
  amount: json['amount'] as String,
  balanceAfter: json['balance_after'] as String,
  orderCode: json['order_code'] as String?,
  orderUuid: json['order_uuid'] as String?,
  note: json['note'] as String?,
  createdAt: json['created_at'] as String,
);

Map<String, dynamic> _$Entries2ToJson(Entries2 instance) => <String, dynamic>{
  'uuid': instance.uuid,
  'type': instance.type,
  'amount': instance.amount,
  'balance_after': instance.balanceAfter,
  'order_code': instance.orderCode,
  'order_uuid': instance.orderUuid,
  'note': instance.note,
  'created_at': instance.createdAt,
};
