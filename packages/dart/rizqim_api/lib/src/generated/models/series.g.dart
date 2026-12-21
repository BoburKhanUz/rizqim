// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'series.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Series _$SeriesFromJson(Map<String, dynamic> json) => Series(
  date: json['date'] as String,
  count: (json['count'] as num).toInt(),
  average: json['average'] as String,
);

Map<String, dynamic> _$SeriesToJson(Series instance) => <String, dynamic>{
  'date': instance.date,
  'count': instance.count,
  'average': instance.average,
};
