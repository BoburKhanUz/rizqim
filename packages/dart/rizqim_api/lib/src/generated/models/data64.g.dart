// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data64.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data64 _$Data64FromJson(Map<String, dynamic> json) => Data64(
  courier: Courier8.fromJson(json['courier'] as Map<String, dynamic>),
  shift: json['shift'] == null
      ? null
      : Shift5.fromJson(json['shift'] as Map<String, dynamic>),
  ingest: json['ingest'],
  settings: Settings2.fromJson(json['settings'] as Map<String, dynamic>),
  gps: json['gps'],
  cash: json['cash'],
  release: Release3.fromJson(json['release'] as Map<String, dynamic>),
  serverTime: json['server_time'] as String,
  rev: json['rev'] as String?,
);

Map<String, dynamic> _$Data64ToJson(Data64 instance) => <String, dynamic>{
  'courier': instance.courier,
  'shift': instance.shift,
  'ingest': instance.ingest,
  'settings': instance.settings,
  'gps': instance.gps,
  'cash': instance.cash,
  'release': instance.release,
  'server_time': instance.serverTime,
  'rev': instance.rev,
};
