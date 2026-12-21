// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'rows6.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Rows6 _$Rows6FromJson(Map<String, dynamic> json) => Rows6(
  paymentUuid: json['payment_uuid'] as String,
  kind: json['kind'] as String,
  tender: json['tender'] as String?,
  amount: json['amount'] as String,
  retain: json['retain'] as String,
  refund: json['refund'] as String,
  refundPath: json['refund_path'] as String?,
);

Map<String, dynamic> _$Rows6ToJson(Rows6 instance) => <String, dynamic>{
  'payment_uuid': instance.paymentUuid,
  'kind': instance.kind,
  'tender': instance.tender,
  'amount': instance.amount,
  'retain': instance.retain,
  'refund': instance.refund,
  'refund_path': instance.refundPath,
};
