// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data22.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data22 _$Data22FromJson(Map<String, dynamic> json) => Data22(
  shift: Shift3.fromJson(json['shift'] as Map<String, dynamic>),
  ingest: json['ingest'] == null
      ? null
      : Ingest2.fromJson(json['ingest'] as Map<String, dynamic>),
  gps: json['gps'] == null
      ? null
      : Gps2.fromJson(json['gps'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data22ToJson(Data22 instance) => <String, dynamic>{
  'shift': instance.shift,
  'ingest': instance.ingest,
  'gps': instance.gps,
};
