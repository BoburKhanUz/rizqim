// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'heatmap.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Heatmap _$HeatmapFromJson(Map<String, dynamic> json) => Heatmap(
  timezone: json['timezone'] as String,
  basis: json['basis'] as String,
  max: (json['max'] as num).toInt(),
  total: (json['total'] as num).toInt(),
  rows: (json['rows'] as List<dynamic>)
      .map((e) => Rows4.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$HeatmapToJson(Heatmap instance) => <String, dynamic>{
  'timezone': instance.timezone,
  'basis': instance.basis,
  'max': instance.max,
  'total': instance.total,
  'rows': instance.rows,
};
