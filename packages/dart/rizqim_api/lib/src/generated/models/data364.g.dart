// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data364.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data364 _$Data364FromJson(Map<String, dynamic> json) => Data364(
  phone: json['phone'] as String,
  expiresIn: (json['expires_in'] as num).toInt(),
  resendIn: (json['resend_in'] as num).toInt(),
);

Map<String, dynamic> _$Data364ToJson(Data364 instance) => <String, dynamic>{
  'phone': instance.phone,
  'expires_in': instance.expiresIn,
  'resend_in': instance.resendIn,
};
