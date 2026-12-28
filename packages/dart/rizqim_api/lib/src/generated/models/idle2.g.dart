// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'idle2.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Idle2 _$Idle2FromJson(Map<String, dynamic> json) => Idle2(
  sampleS: (json['sample_s'] as num).toInt(),
  minDistanceM: (json['min_distance_m'] as num).toInt(),
  uploadS: (json['upload_s'] as num).toInt(),
);

Map<String, dynamic> _$Idle2ToJson(Idle2 instance) => <String, dynamic>{
  'sample_s': instance.sampleS,
  'min_distance_m': instance.minDistanceM,
  'upload_s': instance.uploadS,
};
