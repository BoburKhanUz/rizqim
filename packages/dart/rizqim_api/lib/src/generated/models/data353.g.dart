// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data353.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data353 _$Data353FromJson(Map<String, dynamic> json) => Data353(
  phone: json['phone'] as String,
  expiresIn: (json['expires_in'] as num).toInt(),
  resendIn: (json['resend_in'] as num).toInt(),
);

Map<String, dynamic> _$Data353ToJson(Data353 instance) => <String, dynamic>{
  'phone': instance.phone,
  'expires_in': instance.expiresIn,
  'resend_in': instance.resendIn,
};
