// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data67.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data67 _$Data67FromJson(Map<String, dynamic> json) => Data67(
  shift: Shift7.fromJson(json['shift'] as Map<String, dynamic>),
  ingest: json['ingest'],
  gps: json['gps'],
);

Map<String, dynamic> _$Data67ToJson(Data67 instance) => <String, dynamic>{
  'shift': instance.shift,
  'ingest': instance.ingest,
  'gps': instance.gps,
};
