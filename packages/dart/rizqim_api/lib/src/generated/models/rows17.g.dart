// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'rows17.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Rows17 _$Rows17FromJson(Map<String, dynamic> json) => Rows17(
  uuid: json['uuid'] as String,
  tender: json['tender'] as String,
  amount: json['amount'] as String,
  paidAt: json['paid_at'] as String?,
);

Map<String, dynamic> _$Rows17ToJson(Rows17 instance) => <String, dynamic>{
  'uuid': instance.uuid,
  'tender': instance.tender,
  'amount': instance.amount,
  'paid_at': instance.paidAt,
};
