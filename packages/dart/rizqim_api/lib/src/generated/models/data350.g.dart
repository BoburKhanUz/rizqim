// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data350.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data350 _$Data350FromJson(Map<String, dynamic> json) => Data350(
  phone: json['phone'] as String,
  expiresIn: (json['expires_in'] as num).toInt(),
  resendIn: (json['resend_in'] as num).toInt(),
);

Map<String, dynamic> _$Data350ToJson(Data350 instance) => <String, dynamic>{
  'phone': instance.phone,
  'expires_in': instance.expiresIn,
  'resend_in': instance.resendIn,
};
