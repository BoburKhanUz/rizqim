// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'active.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Active _$ActiveFromJson(Map<String, dynamic> json) => Active(
  sampleS: (json['sample_s'] as num).toInt(),
  minDistanceM: (json['min_distance_m'] as num).toInt(),
  uploadS: (json['upload_s'] as num).toInt(),
);

Map<String, dynamic> _$ActiveToJson(Active instance) => <String, dynamic>{
  'sample_s': instance.sampleS,
  'min_distance_m': instance.minDistanceM,
  'upload_s': instance.uploadS,
};
