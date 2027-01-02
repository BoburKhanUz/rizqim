// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'categories2.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Categories2 _$Categories2FromJson(Map<String, dynamic> json) => Categories2(
  categoryId: (json['category_id'] as num).toInt(),
  stationId: (json['station_id'] as num).toInt(),
);

Map<String, dynamic> _$Categories2ToJson(Categories2 instance) =>
    <String, dynamic>{
      'category_id': instance.categoryId,
      'station_id': instance.stationId,
    };
