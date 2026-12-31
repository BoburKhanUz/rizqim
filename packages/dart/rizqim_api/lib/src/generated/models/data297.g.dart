// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data297.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data297 _$Data297FromJson(Map<String, dynamic> json) => Data297(
  date: json['date'] as String,
  state: StoryState.fromJson(json['state'] as String),
  holiday: json['holiday'] as bool,
  mode: StoryMode.fromJson(json['mode'] as String),
  value: json['value'] as String?,
  coveragePercent: json['coverage_percent'] as String?,
  comparedValue: json['compared_value'] as String?,
  refunded: json['refunded'] as String?,
  baseDate: json['base_date'] as String?,
  baseValue: json['base_value'] as String?,
  difference: json['difference'] as String?,
  direction: StoryDirection.fromJson(json['direction'] as String),
  reasons: (json['reasons'] as List<dynamic>)
      .map((e) => Reasons.fromJson(e as Map<String, dynamic>))
      .toList(),
  other: json['other'] as String?,
);

Map<String, dynamic> _$Data297ToJson(Data297 instance) => <String, dynamic>{
  'date': instance.date,
  'state': instance.state,
  'holiday': instance.holiday,
  'mode': instance.mode,
  'value': instance.value,
  'coverage_percent': instance.coveragePercent,
  'compared_value': instance.comparedValue,
  'refunded': instance.refunded,
  'base_date': instance.baseDate,
  'base_value': instance.baseValue,
  'difference': instance.difference,
  'direction': instance.direction,
  'reasons': instance.reasons,
  'other': instance.other,
};
