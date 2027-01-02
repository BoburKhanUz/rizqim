// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data85.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data85 _$Data85FromJson(Map<String, dynamic> json) => Data85(
  shift: Shift7.fromJson(json['shift'] as Map<String, dynamic>),
  ingest: json['ingest'],
  gps: json['gps'],
);

Map<String, dynamic> _$Data85ToJson(Data85 instance) => <String, dynamic>{
  'shift': instance.shift,
  'ingest': instance.ingest,
  'gps': instance.gps,
};
