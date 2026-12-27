// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'app.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

App _$AppFromJson(Map<String, dynamic> json) => App(
  minBuild: (json['min_build'] as num?)?.toInt(),
  latestBuild: (json['latest_build'] as num?)?.toInt(),
  updateUrl: json['update_url'] as String?,
);

Map<String, dynamic> _$AppToJson(App instance) => <String, dynamic>{
  'min_build': instance.minBuild,
  'latest_build': instance.latestBuild,
  'update_url': instance.updateUrl,
};
