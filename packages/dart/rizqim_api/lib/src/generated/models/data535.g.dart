// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data535.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data535 _$Data535FromJson(Map<String, dynamic> json) => Data535(
  device: Device29.fromJson(json['device'] as Map<String, dynamic>),
  store: json['store'] == null
      ? null
      : Store8.fromJson(json['store'] as Map<String, dynamic>),
  branch: json['branch'] == null
      ? null
      : Branch23.fromJson(json['branch'] as Map<String, dynamic>),
  branches: (json['branches'] as List<dynamic>)
      .map((e) => Branches7.fromJson(e as Map<String, dynamic>))
      .toList(),
  appRelease: json['app_release'] == null
      ? null
      : AppRelease.fromJson(json['app_release'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data535ToJson(Data535 instance) => <String, dynamic>{
  'device': instance.device,
  'store': instance.store,
  'branch': instance.branch,
  'branches': instance.branches,
  'app_release': instance.appRelease,
};
