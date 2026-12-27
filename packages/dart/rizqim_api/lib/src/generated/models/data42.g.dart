// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data42.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data42 _$Data42FromJson(Map<String, dynamic> json) => Data42(
  paymentUrl: json['payment_url'] as String,
  paymentMethod: json['payment_method'] as String,
  expiresAt: json['expires_at'] as String?,
);

Map<String, dynamic> _$Data42ToJson(Data42 instance) => <String, dynamic>{
  'payment_url': instance.paymentUrl,
  'payment_method': instance.paymentMethod,
  'expires_at': instance.expiresAt,
};
