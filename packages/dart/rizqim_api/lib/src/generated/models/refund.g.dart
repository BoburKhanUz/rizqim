// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'refund.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Refund _$RefundFromJson(Map<String, dynamic> json) => Refund(
  uuid: json['uuid'] as String,
  amount: json['amount'] as String,
  method: json['method'] as String,
  reason: json['reason'] as String,
  shiftUuid: json['shift_uuid'] as String?,
  createdAt: json['created_at'] as String?,
);

Map<String, dynamic> _$RefundToJson(Refund instance) => <String, dynamic>{
  'uuid': instance.uuid,
  'amount': instance.amount,
  'method': instance.method,
  'reason': instance.reason,
  'shift_uuid': instance.shiftUuid,
  'created_at': instance.createdAt,
};
