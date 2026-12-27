// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'gps.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Gps _$GpsFromJson(Map<String, dynamic> json) => Gps(
  active: Active.fromJson(json['active'] as Map<String, dynamic>),
  idle: json['idle'] == null
      ? null
      : Idle.fromJson(json['idle'] as Map<String, dynamic>),
  paused: Paused.fromJson(json['paused'] as Map<String, dynamic>),
  maxBatch: (json['max_batch'] as num).toInt(),
  maxAgeS: (json['max_age_s'] as num).toInt(),
);

Map<String, dynamic> _$GpsToJson(Gps instance) => <String, dynamic>{
  'active': instance.active,
  'idle': instance.idle,
  'paused': instance.paused,
  'max_batch': instance.maxBatch,
  'max_age_s': instance.maxAgeS,
};
