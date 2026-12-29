// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data327.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data327 _$Data327FromJson(Map<String, dynamic> json) => Data327(
  count: Count7.fromJson(json['count'] as Map<String, dynamic>),
  lines: (json['lines'] as List<dynamic>)
      .map((e) => Lines26.fromJson(e as Map<String, dynamic>))
      .toList(),
  afterCount: AfterCount.fromJson(json['after_count'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data327ToJson(Data327 instance) => <String, dynamic>{
  'count': instance.count,
  'lines': instance.lines,
  'after_count': instance.afterCount,
};
