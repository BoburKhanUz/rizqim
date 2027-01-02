// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data40.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data40 _$Data40FromJson(Map<String, dynamic> json) => Data40(
  accepted: (json['accepted'] as num).toInt(),
  uploadS: (json['upload_s'] as num).toInt(),
  sampleS: (json['sample_s'] as num).toInt(),
  rev: json['rev'] as String?,
  shift: IngestShift.fromJson(json['shift'] as String),
);

Map<String, dynamic> _$Data40ToJson(Data40 instance) => <String, dynamic>{
  'accepted': instance.accepted,
  'upload_s': instance.uploadS,
  'sample_s': instance.sampleS,
  'rev': instance.rev,
  'shift': instance.shift,
};
