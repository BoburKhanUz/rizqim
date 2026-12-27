// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data465.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data465 _$Data465FromJson(Map<String, dynamic> json) => Data465(
  device: Device28.fromJson(json['device'] as Map<String, dynamic>),
  store: json['store'] == null
      ? null
      : Store6.fromJson(json['store'] as Map<String, dynamic>),
  branch: json['branch'] == null
      ? null
      : Branch22.fromJson(json['branch'] as Map<String, dynamic>),
  branches: (json['branches'] as List<dynamic>)
      .map((e) => Branches6.fromJson(e as Map<String, dynamic>))
      .toList(),
  appRelease: json['app_release'] == null
      ? null
      : AppRelease.fromJson(json['app_release'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data465ToJson(Data465 instance) => <String, dynamic>{
  'device': instance.device,
  'store': instance.store,
  'branch': instance.branch,
  'branches': instance.branches,
  'app_release': instance.appRelease,
};
