// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data348.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data348 _$Data348FromJson(Map<String, dynamic> json) => Data348(
  phone: json['phone'] as String,
  expiresIn: (json['expires_in'] as num).toInt(),
  resendIn: (json['resend_in'] as num).toInt(),
);

Map<String, dynamic> _$Data348ToJson(Data348 instance) => <String, dynamic>{
  'phone': instance.phone,
  'expires_in': instance.expiresIn,
  'resend_in': instance.resendIn,
};
