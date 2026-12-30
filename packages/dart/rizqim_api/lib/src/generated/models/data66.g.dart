// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data66.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data66 _$Data66FromJson(Map<String, dynamic> json) => Data66(
  shift: Shift7.fromJson(json['shift'] as Map<String, dynamic>),
  ingest: json['ingest'],
  gps: json['gps'],
);

Map<String, dynamic> _$Data66ToJson(Data66 instance) => <String, dynamic>{
  'shift': instance.shift,
  'ingest': instance.ingest,
  'gps': instance.gps,
};
