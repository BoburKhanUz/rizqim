// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data23.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data23 _$Data23FromJson(Map<String, dynamic> json) => Data23(
  courier: Courier.fromJson(json['courier'] as Map<String, dynamic>),
  shift: json['shift'] == null
      ? null
      : Shift.fromJson(json['shift'] as Map<String, dynamic>),
  ingest: json['ingest'] == null
      ? null
      : Ingest.fromJson(json['ingest'] as Map<String, dynamic>),
  settings: Settings.fromJson(json['settings'] as Map<String, dynamic>),
  gps: json['gps'] == null
      ? null
      : Gps.fromJson(json['gps'] as Map<String, dynamic>),
  cash: json['cash'] == null
      ? null
      : Cash.fromJson(json['cash'] as Map<String, dynamic>),
  release: Release2.fromJson(json['release'] as Map<String, dynamic>),
  serverTime: json['server_time'] as String,
  rev: json['rev'] as String,
);

Map<String, dynamic> _$Data23ToJson(Data23 instance) => <String, dynamic>{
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
