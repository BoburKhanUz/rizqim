// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data330.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data330 _$Data330FromJson(Map<String, dynamic> json) => Data330(
  count: Count4.fromJson(json['count'] as Map<String, dynamic>),
  lines: (json['lines'] as List<dynamic>)
      .map((e) => Lines26.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data330ToJson(Data330 instance) => <String, dynamic>{
  'count': instance.count,
  'lines': instance.lines,
};
