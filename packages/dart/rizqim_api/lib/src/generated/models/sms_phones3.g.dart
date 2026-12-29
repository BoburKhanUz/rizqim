// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'sms_phones3.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

SmsPhones3 _$SmsPhones3FromJson(Map<String, dynamic> json) => SmsPhones3(
  n: (json['n'] as num).toInt(),
  phone: json['phone'] as String,
  verifiedAt: json['verified_at'] as String,
);

Map<String, dynamic> _$SmsPhones3ToJson(SmsPhones3 instance) =>
    <String, dynamic>{
      'n': instance.n,
      'phone': instance.phone,
      'verified_at': instance.verifiedAt,
    };
