// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'reports.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Reports _$ReportsFromJson(Map<String, dynamic> json) => Reports(
  app: json['app'] as String,
  type: json['type'] as String?,
  message: json['message'] as String?,
  stack: json['stack'] as String?,
  release: json['release'] as String?,
  platform: json['platform'] as String?,
  path: json['path'] as String?,
  context: json['context'] as Map<String, dynamic>?,
);

Map<String, dynamic> _$ReportsToJson(Reports instance) => <String, dynamic>{
  'app': instance.app,
  'type': instance.type,
  'message': instance.message,
  'stack': instance.stack,
  'release': instance.release,
  'platform': instance.platform,
  'path': instance.path,
  'context': instance.context,
};
