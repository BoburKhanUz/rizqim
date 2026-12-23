// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data268.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data268 _$Data268FromJson(Map<String, dynamic> json) => Data268(
  count: Count7.fromJson(json['count'] as Map<String, dynamic>),
  lines: (json['lines'] as List<dynamic>)
      .map((e) => Lines26.fromJson(e as Map<String, dynamic>))
      .toList(),
  afterCount: AfterCount.fromJson(json['after_count'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data268ToJson(Data268 instance) => <String, dynamic>{
  'count': instance.count,
  'lines': instance.lines,
  'after_count': instance.afterCount,
};
