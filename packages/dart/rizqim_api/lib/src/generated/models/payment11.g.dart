// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'payment11.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Payment11 _$Payment11FromJson(Map<String, dynamic> json) => Payment11(
  method: json['method'] as String?,
  tendered: json['tendered'] as String?,
  change: json['change'] as String?,
  qr: json['qr'] == null
      ? null
      : Qr2.fromJson(json['qr'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Payment11ToJson(Payment11 instance) => <String, dynamic>{
  'method': instance.method,
  'tendered': instance.tendered,
  'change': instance.change,
  'qr': instance.qr,
};
