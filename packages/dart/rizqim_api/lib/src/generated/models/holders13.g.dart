// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'holders13.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Holders13 _$Holders13FromJson(Map<String, dynamic> json) => Holders13(
  mode: json['mode'] as String,
  staff: json['staff'] == null
      ? null
      : Staff45.fromJson(json['staff'] as Map<String, dynamic>),
  amount: json['amount'] as String,
);

Map<String, dynamic> _$Holders13ToJson(Holders13 instance) => <String, dynamic>{
  'mode': instance.mode,
  'staff': instance.staff,
  'amount': instance.amount,
};
