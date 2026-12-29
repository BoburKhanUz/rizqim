// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data347.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data347 _$Data347FromJson(Map<String, dynamic> json) => Data347(
  branchId: (json['branch_id'] as num).toInt(),
  smsEnabled: json['sms_enabled'] as bool,
  smsPhones: (json['sms_phones'] as List<dynamic>)
      .map((e) => SmsPhones2.fromJson(e as Map<String, dynamic>))
      .toList(),
  maxSmsPhones: (json['max_sms_phones'] as num).toInt(),
);

Map<String, dynamic> _$Data347ToJson(Data347 instance) => <String, dynamic>{
  'branch_id': instance.branchId,
  'sms_enabled': instance.smsEnabled,
  'sms_phones': instance.smsPhones,
  'max_sms_phones': instance.maxSmsPhones,
};
