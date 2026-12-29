// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data23.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data23 _$Data23FromJson(Map<String, dynamic> json) => Data23(
  shift: Shift3.fromJson(json['shift'] as Map<String, dynamic>),
  ingest: json['ingest'] == null
      ? null
      : Ingest2.fromJson(json['ingest'] as Map<String, dynamic>),
  gps: json['gps'] == null
      ? null
      : Gps2.fromJson(json['gps'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data23ToJson(Data23 instance) => <String, dynamic>{
  'shift': instance.shift,
  'ingest': instance.ingest,
  'gps': instance.gps,
};
