// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data277.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data277 _$Data277FromJson(Map<String, dynamic> json) => Data277(
  period: Period7.fromJson(json['period'] as Map<String, dynamic>),
  collecting: json['collecting'] as bool,
  dataSince: json['data_since'] as String?,
  minGroup: (json['min_group'] as num).toInt(),
  suppressedWeeks: (json['suppressed_weeks'] as num).toInt(),
  steps: (json['steps'] as List<dynamic>)
      .map((e) => Steps.fromJson(e as Map<String, dynamic>))
      .toList(),
  weeks: (json['weeks'] as List<dynamic>)
      .map((e) => Weeks.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data277ToJson(Data277 instance) => <String, dynamic>{
  'period': instance.period,
  'collecting': instance.collecting,
  'data_since': instance.dataSince,
  'min_group': instance.minGroup,
  'suppressed_weeks': instance.suppressedWeeks,
  'steps': instance.steps,
  'weeks': instance.weeks,
};
