// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data253.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data253 _$Data253FromJson(Map<String, dynamic> json) => Data253(
  serverTime: json['server_time'] as String,
  complete: json['complete'] as bool,
  stoppedReason: json['stopped_reason'] as String?,
  file: File.fromJson(json['file'] as Map<String, dynamic>),
  device: Device12.fromJson(json['device'] as Map<String, dynamic>),
  totals: Totals3.fromJson(json['totals'] as Map<String, dynamic>),
  results: (json['results'] as List<dynamic>)
      .map((e) => Results2.fromJson(e as Map<String, dynamic>))
      .toList(),
  skipped: (json['skipped'] as List<dynamic>)
      .map((e) => Skipped2.fromJson(e as Map<String, dynamic>))
      .toList(),
  warnings: (json['warnings'] as List<dynamic>)
      .map((e) => Warnings.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data253ToJson(Data253 instance) => <String, dynamic>{
  'server_time': instance.serverTime,
  'complete': instance.complete,
  'stopped_reason': instance.stoppedReason,
  'file': instance.file,
  'device': instance.device,
  'totals': instance.totals,
  'results': instance.results,
  'skipped': instance.skipped,
  'warnings': instance.warnings,
};
