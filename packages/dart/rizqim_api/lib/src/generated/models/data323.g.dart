// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data323.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data323 _$Data323FromJson(Map<String, dynamic> json) => Data323(
  count: Count4.fromJson(json['count'] as Map<String, dynamic>),
  lines: (json['lines'] as List<dynamic>)
      .map((e) => Lines24.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data323ToJson(Data323 instance) => <String, dynamic>{
  'count': instance.count,
  'lines': instance.lines,
};
