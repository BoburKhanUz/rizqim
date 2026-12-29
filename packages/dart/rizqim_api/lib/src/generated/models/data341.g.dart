// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data341.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data341 _$Data341FromJson(Map<String, dynamic> json) => Data341(
  phone: json['phone'] as String,
  expiresIn: (json['expires_in'] as num).toInt(),
  resendIn: (json['resend_in'] as num).toInt(),
);

Map<String, dynamic> _$Data341ToJson(Data341 instance) => <String, dynamic>{
  'phone': instance.phone,
  'expires_in': instance.expiresIn,
  'resend_in': instance.resendIn,
};
