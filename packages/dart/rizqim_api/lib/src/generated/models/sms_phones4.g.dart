// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'sms_phones4.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

SmsPhones4 _$SmsPhones4FromJson(Map<String, dynamic> json) => SmsPhones4(
  n: (json['n'] as num).toInt(),
  phone: json['phone'] as String,
  verifiedAt: json['verified_at'] as String,
);

Map<String, dynamic> _$SmsPhones4ToJson(SmsPhones4 instance) =>
    <String, dynamic>{
      'n': instance.n,
      'phone': instance.phone,
      'verified_at': instance.verifiedAt,
    };
