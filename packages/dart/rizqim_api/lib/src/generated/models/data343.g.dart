// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data343.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data343 _$Data343FromJson(Map<String, dynamic> json) => Data343(
  phone: json['phone'] as String,
  expiresIn: (json['expires_in'] as num).toInt(),
  resendIn: (json['resend_in'] as num).toInt(),
);

Map<String, dynamic> _$Data343ToJson(Data343 instance) => <String, dynamic>{
  'phone': instance.phone,
  'expires_in': instance.expiresIn,
  'resend_in': instance.resendIn,
};
