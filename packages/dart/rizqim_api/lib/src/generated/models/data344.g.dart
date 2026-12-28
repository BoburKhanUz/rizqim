// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data344.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data344 _$Data344FromJson(Map<String, dynamic> json) => Data344(
  branchId: (json['branch_id'] as num).toInt(),
  smsEnabled: json['sms_enabled'] as bool,
  smsPhones: (json['sms_phones'] as List<dynamic>)
      .map((e) => SmsPhones4.fromJson(e as Map<String, dynamic>))
      .toList(),
  maxSmsPhones: (json['max_sms_phones'] as num).toInt(),
);

Map<String, dynamic> _$Data344ToJson(Data344 instance) => <String, dynamic>{
  'branch_id': instance.branchId,
  'sms_enabled': instance.smsEnabled,
  'sms_phones': instance.smsPhones,
  'max_sms_phones': instance.maxSmsPhones,
};
