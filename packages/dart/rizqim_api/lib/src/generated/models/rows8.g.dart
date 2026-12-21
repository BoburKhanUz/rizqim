// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'rows8.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Rows8 _$Rows8FromJson(Map<String, dynamic> json) => Rows8(
  uuid: json['uuid'] as String,
  tender: json['tender'] as String,
  amount: json['amount'] as String,
  paidAt: json['paid_at'] as String?,
);

Map<String, dynamic> _$Rows8ToJson(Rows8 instance) => <String, dynamic>{
  'uuid': instance.uuid,
  'tender': instance.tender,
  'amount': instance.amount,
  'paid_at': instance.paidAt,
};
