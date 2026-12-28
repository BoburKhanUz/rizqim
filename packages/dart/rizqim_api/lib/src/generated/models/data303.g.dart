// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data303.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data303 _$Data303FromJson(Map<String, dynamic> json) => Data303(
  count: Count4.fromJson(json['count'] as Map<String, dynamic>),
  lines: (json['lines'] as List<dynamic>)
      .map((e) => Lines24.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data303ToJson(Data303 instance) => <String, dynamic>{
  'count': instance.count,
  'lines': instance.lines,
};
