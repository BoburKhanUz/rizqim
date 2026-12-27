// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data66.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data66 _$Data66FromJson(Map<String, dynamic> json) => Data66(
  paymentUrl: json['payment_url'] as String,
  paymentMethod: json['payment_method'] as String,
  expiresAt: json['expires_at'] as String?,
);

Map<String, dynamic> _$Data66ToJson(Data66 instance) => <String, dynamic>{
  'payment_url': instance.paymentUrl,
  'payment_method': instance.paymentMethod,
  'expires_at': instance.expiresAt,
};
