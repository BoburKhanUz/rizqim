// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'series2.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Series2 _$Series2FromJson(Map<String, dynamic> json) => Series2(
  date: json['date'] as String,
  count: (json['count'] as num).toInt(),
  average: json['average'] as String,
);

Map<String, dynamic> _$Series2ToJson(Series2 instance) => <String, dynamic>{
  'date': instance.date,
  'count': instance.count,
  'average': instance.average,
};
