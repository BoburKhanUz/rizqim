// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'ratings.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Ratings _$RatingsFromJson(Map<String, dynamic> json) => Ratings(
  basis: json['basis'] as String,
  count: (json['count'] as num).toInt(),
  average: json['average'] as String?,
  distribution: (json['distribution'] as List<dynamic>)
      .map((e) => (e as num).toInt())
      .toList(),
  series: (json['series'] as List<dynamic>)
      .map((e) => Series2.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$RatingsToJson(Ratings instance) => <String, dynamic>{
  'basis': instance.basis,
  'count': instance.count,
  'average': instance.average,
  'distribution': instance.distribution,
  'series': instance.series,
};
