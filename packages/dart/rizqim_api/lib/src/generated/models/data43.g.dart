// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data43.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data43 _$Data43FromJson(Map<String, dynamic> json) => Data43(
  shift: Shift3.fromJson(json['shift'] as Map<String, dynamic>),
  ingest: json['ingest'] == null
      ? null
      : Ingest2.fromJson(json['ingest'] as Map<String, dynamic>),
  gps: json['gps'] == null
      ? null
      : Gps2.fromJson(json['gps'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data43ToJson(Data43 instance) => <String, dynamic>{
  'shift': instance.shift,
  'ingest': instance.ingest,
  'gps': instance.gps,
};
