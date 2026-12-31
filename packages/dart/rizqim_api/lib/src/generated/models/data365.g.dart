// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data365.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data365 _$Data365FromJson(Map<String, dynamic> json) => Data365(
  phone: json['phone'] as String,
  expiresIn: (json['expires_in'] as num).toInt(),
  resendIn: (json['resend_in'] as num).toInt(),
);

Map<String, dynamic> _$Data365ToJson(Data365 instance) => <String, dynamic>{
  'phone': instance.phone,
  'expires_in': instance.expiresIn,
  'resend_in': instance.resendIn,
};
