// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data333.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data333 _$Data333FromJson(Map<String, dynamic> json) => Data333(
  count: Count7.fromJson(json['count'] as Map<String, dynamic>),
  lines: (json['lines'] as List<dynamic>)
      .map((e) => Lines28.fromJson(e as Map<String, dynamic>))
      .toList(),
  afterCount: AfterCount.fromJson(json['after_count'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data333ToJson(Data333 instance) => <String, dynamic>{
  'count': instance.count,
  'lines': instance.lines,
  'after_count': instance.afterCount,
};
