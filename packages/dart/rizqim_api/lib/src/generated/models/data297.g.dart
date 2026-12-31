// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data297.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data297 _$Data297FromJson(Map<String, dynamic> json) => Data297(
  date: json['date'] as String,
  finished: json['finished'] as bool,
  hasSales: json['has_sales'] as bool,
  mode: StoryMode.fromJson(json['mode'] as String),
  value: json['value'] as String?,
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
  'finished': instance.finished,
  'has_sales': instance.hasSales,
  'mode': instance.mode,
  'value': instance.value,
  'base_date': instance.baseDate,
  'base_value': instance.baseValue,
  'difference': instance.difference,
  'direction': instance.direction,
  'reasons': instance.reasons,
  'other': instance.other,
};
