// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data273.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data273 _$Data273FromJson(Map<String, dynamic> json) => Data273(
  count: Count7.fromJson(json['count'] as Map<String, dynamic>),
  lines: (json['lines'] as List<dynamic>)
      .map((e) => Lines26.fromJson(e as Map<String, dynamic>))
      .toList(),
  afterCount: AfterCount.fromJson(json['after_count'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data273ToJson(Data273 instance) => <String, dynamic>{
  'count': instance.count,
  'lines': instance.lines,
  'after_count': instance.afterCount,
};
