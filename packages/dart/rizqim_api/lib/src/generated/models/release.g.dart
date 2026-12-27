// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'release.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Release _$ReleaseFromJson(Map<String, dynamic> json) => Release(
  state: State.fromJson(json['state'] as String),
  minVersion: json['min_version'] as String,
  latest: json['latest'] as String,
  url: json['url'] as String,
);

Map<String, dynamic> _$ReleaseToJson(Release instance) => <String, dynamic>{
  'state': instance.state,
  'min_version': instance.minVersion,
  'latest': instance.latest,
  'url': instance.url,
};
