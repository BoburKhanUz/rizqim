// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'photos9.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Photos9 _$Photos9FromJson(Map<String, dynamic> json) => Photos9(
  n: (json['n'] as num).toInt(),
  status: MenuImportPhotoStatus.fromJson(json['status'] as String),
  reason: json['reason'] == null
      ? null
      : MenuImportPhotoFailure.fromJson(json['reason'] as String),
  lines: (json['lines'] as num).toInt(),
  width: (json['width'] as num).toInt(),
  height: (json['height'] as num).toInt(),
);

Map<String, dynamic> _$Photos9ToJson(Photos9 instance) => <String, dynamic>{
  'n': instance.n,
  'status': instance.status,
  'reason': instance.reason,
  'lines': instance.lines,
  'width': instance.width,
  'height': instance.height,
};
