// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'period9.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Period9 _$Period9FromJson(Map<String, dynamic> json) => Period9(
  from: json['from'] as String,
  to: json['to'] as String,
  weeks: (json['weeks'] as num).toInt(),
  timezone: json['timezone'] as String,
);

Map<String, dynamic> _$Period9ToJson(Period9 instance) => <String, dynamic>{
  'from': instance.from,
  'to': instance.to,
  'weeks': instance.weeks,
  'timezone': instance.timezone,
};
