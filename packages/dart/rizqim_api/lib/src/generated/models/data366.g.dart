// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data366.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data366 _$Data366FromJson(Map<String, dynamic> json) => Data366(
  branchId: (json['branch_id'] as num).toInt(),
  smsEnabled: json['sms_enabled'] as bool,
  smsPhones: (json['sms_phones'] as List<dynamic>)
      .map((e) => SmsPhones3.fromJson(e as Map<String, dynamic>))
      .toList(),
  maxSmsPhones: (json['max_sms_phones'] as num).toInt(),
);

Map<String, dynamic> _$Data366ToJson(Data366 instance) => <String, dynamic>{
  'branch_id': instance.branchId,
  'sms_enabled': instance.smsEnabled,
  'sms_phones': instance.smsPhones,
  'max_sms_phones': instance.maxSmsPhones,
};
