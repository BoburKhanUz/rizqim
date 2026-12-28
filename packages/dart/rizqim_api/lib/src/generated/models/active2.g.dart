// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'active2.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Active2 _$Active2FromJson(Map<String, dynamic> json) => Active2(
  sampleS: (json['sample_s'] as num).toInt(),
  minDistanceM: (json['min_distance_m'] as num).toInt(),
  uploadS: (json['upload_s'] as num).toInt(),
);

Map<String, dynamic> _$Active2ToJson(Active2 instance) => <String, dynamic>{
  'sample_s': instance.sampleS,
  'min_distance_m': instance.minDistanceM,
  'upload_s': instance.uploadS,
};
