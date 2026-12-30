// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'release3.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Release3 _$Release3FromJson(Map<String, dynamic> json) => Release3(
  state: AppReleaseState.fromJson(json['state'] as String),
  latest: json['latest'] as String?,
  url: json['url'] as String?,
);

Map<String, dynamic> _$Release3ToJson(Release3 instance) => <String, dynamic>{
  'state': instance.state,
  'latest': instance.latest,
  'url': instance.url,
};
