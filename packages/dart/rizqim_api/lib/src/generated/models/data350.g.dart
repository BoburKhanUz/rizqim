// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data350.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data350 _$Data350FromJson(Map<String, dynamic> json) => Data350(
  count: Count7.fromJson(json['count'] as Map<String, dynamic>),
  lines: (json['lines'] as List<dynamic>)
      .map((e) => Lines28.fromJson(e as Map<String, dynamic>))
      .toList(),
  afterCount: AfterCount.fromJson(json['after_count'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data350ToJson(Data350 instance) => <String, dynamic>{
  'count': instance.count,
  'lines': instance.lines,
  'after_count': instance.afterCount,
};
