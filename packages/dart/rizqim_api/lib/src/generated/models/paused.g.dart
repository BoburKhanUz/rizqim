// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'paused.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Paused _$PausedFromJson(Map<String, dynamic> json) => Paused(
  sampleS: (json['sample_s'] as num).toInt(),
  heartbeatS: (json['heartbeat_s'] as num).toInt(),
);

Map<String, dynamic> _$PausedToJson(Paused instance) => <String, dynamic>{
  'sample_s': instance.sampleS,
  'heartbeat_s': instance.heartbeatS,
};
