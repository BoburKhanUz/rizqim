// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'holders14.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Holders14 _$Holders14FromJson(Map<String, dynamic> json) => Holders14(
  mode: json['mode'] as String,
  staff: json['staff'] == null
      ? null
      : Staff47.fromJson(json['staff'] as Map<String, dynamic>),
  amount: json['amount'] as String,
);

Map<String, dynamic> _$Holders14ToJson(Holders14 instance) => <String, dynamic>{
  'mode': instance.mode,
  'staff': instance.staff,
  'amount': instance.amount,
};
