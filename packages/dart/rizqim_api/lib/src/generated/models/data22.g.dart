// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data22.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data22 _$Data22FromJson(Map<String, dynamic> json) => Data22(
  accepted: (json['accepted'] as num).toInt(),
  uploadS: (json['upload_s'] as num).toInt(),
  sampleS: (json['sample_s'] as num).toInt(),
  rev: json['rev'] as String?,
  shift: IngestShift.fromJson(json['shift'] as String),
);

Map<String, dynamic> _$Data22ToJson(Data22 instance) => <String, dynamic>{
  'accepted': instance.accepted,
  'upload_s': instance.uploadS,
  'sample_s': instance.sampleS,
  'rev': instance.rev,
  'shift': instance.shift,
};
