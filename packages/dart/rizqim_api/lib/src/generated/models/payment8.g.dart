// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'payment8.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Payment8 _$Payment8FromJson(Map<String, dynamic> json) => Payment8(
  method: json['method'] as String?,
  tendered: json['tendered'] as String?,
  change: json['change'] as String?,
  qr: json['qr'] == null
      ? null
      : Qr2.fromJson(json['qr'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Payment8ToJson(Payment8 instance) => <String, dynamic>{
  'method': instance.method,
  'tendered': instance.tendered,
  'change': instance.change,
  'qr': instance.qr,
};
