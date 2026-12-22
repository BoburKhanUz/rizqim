// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'rows19.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Rows19 _$Rows19FromJson(Map<String, dynamic> json) => Rows19(
  uuid: json['uuid'] as String,
  tender: json['tender'] as String,
  amount: json['amount'] as String,
  paidAt: json['paid_at'] as String?,
);

Map<String, dynamic> _$Rows19ToJson(Rows19 instance) => <String, dynamic>{
  'uuid': instance.uuid,
  'tender': instance.tender,
  'amount': instance.amount,
  'paid_at': instance.paidAt,
};
