// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data20.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data20 _$Data20FromJson(Map<String, dynamic> json) => Data20(
  enabled: json['enabled'] as bool,
  release: Release.fromJson(json['release'] as Map<String, dynamic>),
  links: Links.fromJson(json['links'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data20ToJson(Data20 instance) => <String, dynamic>{
  'enabled': instance.enabled,
  'release': instance.release,
  'links': instance.links,
};
