// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'period7.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Period7 _$Period7FromJson(Map<String, dynamic> json) => Period7(
  from: json['from'] as String,
  to: json['to'] as String,
  days: (json['days'] as num).toInt(),
  timezone: json['timezone'] as String,
  basis: json['basis'] as String,
  groupBy: json['group_by'] as String,
);

Map<String, dynamic> _$Period7ToJson(Period7 instance) => <String, dynamic>{
  'from': instance.from,
  'to': instance.to,
  'days': instance.days,
  'timezone': instance.timezone,
  'basis': instance.basis,
  'group_by': instance.groupBy,
};
