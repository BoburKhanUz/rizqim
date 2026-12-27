// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'idle.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Idle _$IdleFromJson(Map<String, dynamic> json) => Idle(
  sampleS: (json['sample_s'] as num).toInt(),
  minDistanceM: (json['min_distance_m'] as num).toInt(),
  uploadS: (json['upload_s'] as num).toInt(),
);

Map<String, dynamic> _$IdleToJson(Idle instance) => <String, dynamic>{
  'sample_s': instance.sampleS,
  'min_distance_m': instance.minDistanceM,
  'upload_s': instance.uploadS,
};
