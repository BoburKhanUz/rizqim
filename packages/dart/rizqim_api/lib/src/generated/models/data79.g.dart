// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data79.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data79 _$Data79FromJson(Map<String, dynamic> json) => Data79(
  paymentUrl: json['payment_url'] as String,
  paymentMethod: json['payment_method'] as String,
  expiresAt: json['expires_at'] as String?,
);

Map<String, dynamic> _$Data79ToJson(Data79 instance) => <String, dynamic>{
  'payment_url': instance.paymentUrl,
  'payment_method': instance.paymentMethod,
  'expires_at': instance.expiresAt,
};
