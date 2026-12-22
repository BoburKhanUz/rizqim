// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'rows11.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Rows11 _$Rows11FromJson(Map<String, dynamic> json) => Rows11(
  uuid: json['uuid'] as String,
  tender: json['tender'] as String,
  amount: json['amount'] as String,
  paidAt: json['paid_at'] as String?,
);

Map<String, dynamic> _$Rows11ToJson(Rows11 instance) => <String, dynamic>{
  'uuid': instance.uuid,
  'tender': instance.tender,
  'amount': instance.amount,
  'paid_at': instance.paidAt,
};
