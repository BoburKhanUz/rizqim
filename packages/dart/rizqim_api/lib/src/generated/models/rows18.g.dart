// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'rows18.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Rows18 _$Rows18FromJson(Map<String, dynamic> json) => Rows18(
  uuid: json['uuid'] as String,
  tender: json['tender'] as String,
  amount: json['amount'] as String,
  paidAt: json['paid_at'] as String?,
);

Map<String, dynamic> _$Rows18ToJson(Rows18 instance) => <String, dynamic>{
  'uuid': instance.uuid,
  'tender': instance.tender,
  'amount': instance.amount,
  'paid_at': instance.paidAt,
};
