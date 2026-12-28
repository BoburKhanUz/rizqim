// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data318.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data318 _$Data318FromJson(Map<String, dynamic> json) => Data318(
  count: Count4.fromJson(json['count'] as Map<String, dynamic>),
  lines: (json['lines'] as List<dynamic>)
      .map((e) => Lines24.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data318ToJson(Data318 instance) => <String, dynamic>{
  'count': instance.count,
  'lines': instance.lines,
};
