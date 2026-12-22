// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'rows20.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Rows20 _$Rows20FromJson(Map<String, dynamic> json) => Rows20(
  uuid: json['uuid'] as String,
  tender: json['tender'] as String,
  amount: json['amount'] as String,
  paidAt: json['paid_at'] as String?,
);

Map<String, dynamic> _$Rows20ToJson(Rows20 instance) => <String, dynamic>{
  'uuid': instance.uuid,
  'tender': instance.tender,
  'amount': instance.amount,
  'paid_at': instance.paidAt,
};
