// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data397.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data397 _$Data397FromJson(Map<String, dynamic> json) => Data397(
  phone: json['phone'] as String,
  expiresIn: (json['expires_in'] as num).toInt(),
  resendIn: (json['resend_in'] as num).toInt(),
);

Map<String, dynamic> _$Data397ToJson(Data397 instance) => <String, dynamic>{
  'phone': instance.phone,
  'expires_in': instance.expiresIn,
  'resend_in': instance.resendIn,
};
