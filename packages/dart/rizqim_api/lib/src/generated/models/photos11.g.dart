// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'photos11.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Photos11 _$Photos11FromJson(Map<String, dynamic> json) => Photos11(
  n: (json['n'] as num).toInt(),
  status: MenuImportPhotoStatus.fromJson(json['status'] as String),
  reason: json['reason'] == null
      ? null
      : MenuImportPhotoFailure.fromJson(json['reason'] as String),
  lines: (json['lines'] as num).toInt(),
  width: (json['width'] as num).toInt(),
  height: (json['height'] as num).toInt(),
);

Map<String, dynamic> _$Photos11ToJson(Photos11 instance) => <String, dynamic>{
  'n': instance.n,
  'status': instance.status,
  'reason': instance.reason,
  'lines': instance.lines,
  'width': instance.width,
  'height': instance.height,
};
