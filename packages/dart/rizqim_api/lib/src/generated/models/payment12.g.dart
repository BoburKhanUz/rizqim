// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'payment12.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Payment12 _$Payment12FromJson(Map<String, dynamic> json) => Payment12(
  method: json['method'] as String?,
  tendered: json['tendered'] as String?,
  change: json['change'] as String?,
  qr: json['qr'] == null
      ? null
      : Qr3.fromJson(json['qr'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Payment12ToJson(Payment12 instance) => <String, dynamic>{
  'method': instance.method,
  'tendered': instance.tendered,
  'change': instance.change,
  'qr': instance.qr,
};
