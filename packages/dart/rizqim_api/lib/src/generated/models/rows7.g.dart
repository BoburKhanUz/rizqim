// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'rows7.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Rows7 _$Rows7FromJson(Map<String, dynamic> json) => Rows7(
  uuid: json['uuid'] as String,
  tender: json['tender'] as String,
  amount: json['amount'] as String,
  paidAt: json['paid_at'] as String?,
);

Map<String, dynamic> _$Rows7ToJson(Rows7 instance) => <String, dynamic>{
  'uuid': instance.uuid,
  'tender': instance.tender,
  'amount': instance.amount,
  'paid_at': instance.paidAt,
};
