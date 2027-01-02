// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data107.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data107 _$Data107FromJson(Map<String, dynamic> json) => Data107(
  paymentUrl: json['payment_url'] as String,
  paymentMethod: json['payment_method'] as String,
  expiresAt: json['expires_at'] as String?,
);

Map<String, dynamic> _$Data107ToJson(Data107 instance) => <String, dynamic>{
  'payment_url': instance.paymentUrl,
  'payment_method': instance.paymentMethod,
  'expires_at': instance.expiresAt,
};
