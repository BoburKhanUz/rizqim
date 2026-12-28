// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data77.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data77 _$Data77FromJson(Map<String, dynamic> json) => Data77(
  paymentUrl: json['payment_url'] as String,
  paymentMethod: json['payment_method'] as String,
  expiresAt: json['expires_at'] as String?,
);

Map<String, dynamic> _$Data77ToJson(Data77 instance) => <String, dynamic>{
  'payment_url': instance.paymentUrl,
  'payment_method': instance.paymentMethod,
  'expires_at': instance.expiresAt,
};
