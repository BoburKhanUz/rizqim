// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data434.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data434 _$Data434FromJson(Map<String, dynamic> json) => Data434(
  serverTime: json['server_time'] as String,
  clockSkewSeconds: (json['clock_skew_seconds'] as num?)?.toInt(),
  clockWarning: json['clock_warning'] as bool,
  stoppedAt: (json['stopped_at'] as num?)?.toInt(),
  results: (json['results'] as List<dynamic>)
      .map((e) => Results2.fromJson(e as Map<String, dynamic>))
      .toList(),
  unreadable: (json['unreadable'] as List<dynamic>)
      .map((e) => Unreadable.fromJson(e as Map<String, dynamic>))
      .toList(),
  device: Device23.fromJson(json['device'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data434ToJson(Data434 instance) => <String, dynamic>{
  'server_time': instance.serverTime,
  'clock_skew_seconds': instance.clockSkewSeconds,
  'clock_warning': instance.clockWarning,
  'stopped_at': instance.stoppedAt,
  'results': instance.results,
  'unreadable': instance.unreadable,
  'device': instance.device,
};
