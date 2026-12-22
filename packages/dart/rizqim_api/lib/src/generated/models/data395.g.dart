// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data395.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data395 _$Data395FromJson(Map<String, dynamic> json) => Data395(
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
  device: Device21.fromJson(json['device'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data395ToJson(Data395 instance) => <String, dynamic>{
  'server_time': instance.serverTime,
  'clock_skew_seconds': instance.clockSkewSeconds,
  'clock_warning': instance.clockWarning,
  'stopped_at': instance.stoppedAt,
  'results': instance.results,
  'unreadable': instance.unreadable,
  'device': instance.device,
};
