// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'sms_phones2.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

SmsPhones2 _$SmsPhones2FromJson(Map<String, dynamic> json) => SmsPhones2(
  n: (json['n'] as num).toInt(),
  phone: json['phone'] as String,
  verifiedAt: json['verified_at'] as String,
);

Map<String, dynamic> _$SmsPhones2ToJson(SmsPhones2 instance) =>
    <String, dynamic>{
      'n': instance.n,
      'phone': instance.phone,
      'verified_at': instance.verifiedAt,
    };
