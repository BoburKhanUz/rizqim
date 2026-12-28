// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data342.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data342 _$Data342FromJson(Map<String, dynamic> json) => Data342(
  phone: json['phone'] as String,
  expiresIn: (json['expires_in'] as num).toInt(),
  resendIn: (json['resend_in'] as num).toInt(),
);

Map<String, dynamic> _$Data342ToJson(Data342 instance) => <String, dynamic>{
  'phone': instance.phone,
  'expires_in': instance.expiresIn,
  'resend_in': instance.resendIn,
};
