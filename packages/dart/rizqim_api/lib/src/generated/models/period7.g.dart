// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'period7.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Period7 _$Period7FromJson(Map<String, dynamic> json) => Period7(
  from: json['from'] as String,
  to: json['to'] as String,
  weeks: (json['weeks'] as num).toInt(),
  timezone: json['timezone'] as String,
);

Map<String, dynamic> _$Period7ToJson(Period7 instance) => <String, dynamic>{
  'from': instance.from,
  'to': instance.to,
  'weeks': instance.weeks,
  'timezone': instance.timezone,
};
