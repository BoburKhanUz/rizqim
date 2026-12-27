// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'payment9.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Payment9 _$Payment9FromJson(Map<String, dynamic> json) => Payment9(
  method: json['method'] as String?,
  tendered: json['tendered'] as String?,
  change: json['change'] as String?,
  qr: json['qr'] == null
      ? null
      : Qr3.fromJson(json['qr'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Payment9ToJson(Payment9 instance) => <String, dynamic>{
  'method': instance.method,
  'tendered': instance.tendered,
  'change': instance.change,
  'qr': instance.qr,
};
