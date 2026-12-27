// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'gps2.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Gps2 _$Gps2FromJson(Map<String, dynamic> json) => Gps2(
  active: Active2.fromJson(json['active'] as Map<String, dynamic>),
  idle: json['idle'] == null
      ? null
      : Idle2.fromJson(json['idle'] as Map<String, dynamic>),
  paused: Paused2.fromJson(json['paused'] as Map<String, dynamic>),
  maxBatch: (json['max_batch'] as num).toInt(),
  maxAgeS: (json['max_age_s'] as num).toInt(),
);

Map<String, dynamic> _$Gps2ToJson(Gps2 instance) => <String, dynamic>{
  'active': instance.active,
  'idle': instance.idle,
  'paused': instance.paused,
  'max_batch': instance.maxBatch,
  'max_age_s': instance.maxAgeS,
};
