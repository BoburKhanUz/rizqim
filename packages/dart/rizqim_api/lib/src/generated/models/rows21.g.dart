// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'rows21.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Rows21 _$Rows21FromJson(Map<String, dynamic> json) => Rows21(
  uuid: json['uuid'] as String,
  tender: json['tender'] as String,
  amount: json['amount'] as String,
  paidAt: json['paid_at'] as String?,
);

Map<String, dynamic> _$Rows21ToJson(Rows21 instance) => <String, dynamic>{
  'uuid': instance.uuid,
  'tender': instance.tender,
  'amount': instance.amount,
  'paid_at': instance.paidAt,
};
