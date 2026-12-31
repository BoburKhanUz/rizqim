// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data378.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data378 _$Data378FromJson(Map<String, dynamic> json) => Data378(
  phone: json['phone'] as String,
  expiresIn: (json['expires_in'] as num).toInt(),
  resendIn: (json['resend_in'] as num).toInt(),
);

Map<String, dynamic> _$Data378ToJson(Data378 instance) => <String, dynamic>{
  'phone': instance.phone,
  'expires_in': instance.expiresIn,
  'resend_in': instance.resendIn,
};
