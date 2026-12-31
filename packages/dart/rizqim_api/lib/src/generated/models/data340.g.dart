// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data340.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data340 _$Data340FromJson(Map<String, dynamic> json) => Data340(
  count: Count4.fromJson(json['count'] as Map<String, dynamic>),
  lines: (json['lines'] as List<dynamic>)
      .map((e) => Lines26.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data340ToJson(Data340 instance) => <String, dynamic>{
  'count': instance.count,
  'lines': instance.lines,
};
