// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'release2.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Release2 _$Release2FromJson(Map<String, dynamic> json) => Release2(
  state: AppReleaseState.fromJson(json['state'] as String),
  latest: json['latest'] as String?,
  url: json['url'] as String?,
);

Map<String, dynamic> _$Release2ToJson(Release2 instance) => <String, dynamic>{
  'state': instance.state,
  'latest': instance.latest,
  'url': instance.url,
};
