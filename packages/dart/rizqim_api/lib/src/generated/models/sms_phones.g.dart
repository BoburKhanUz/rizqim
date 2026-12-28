// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'sms_phones.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

SmsPhones _$SmsPhonesFromJson(Map<String, dynamic> json) => SmsPhones(
  n: (json['n'] as num).toInt(),
  phone: json['phone'] as String,
  verifiedAt: json['verified_at'] as String,
);

Map<String, dynamic> _$SmsPhonesToJson(SmsPhones instance) => <String, dynamic>{
  'n': instance.n,
  'phone': instance.phone,
  'verified_at': instance.verifiedAt,
};
