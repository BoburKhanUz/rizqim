// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data399.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data399 _$Data399FromJson(Map<String, dynamic> json) => Data399(
  branchId: (json['branch_id'] as num).toInt(),
  smsEnabled: json['sms_enabled'] as bool,
  smsPhones: (json['sms_phones'] as List<dynamic>)
      .map((e) => SmsPhones4.fromJson(e as Map<String, dynamic>))
      .toList(),
  maxSmsPhones: (json['max_sms_phones'] as num).toInt(),
);

Map<String, dynamic> _$Data399ToJson(Data399 instance) => <String, dynamic>{
  'branch_id': instance.branchId,
  'sms_enabled': instance.smsEnabled,
  'sms_phones': instance.smsPhones,
  'max_sms_phones': instance.maxSmsPhones,
};
