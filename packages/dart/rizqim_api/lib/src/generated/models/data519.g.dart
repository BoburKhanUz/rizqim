// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data519.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data519 _$Data519FromJson(Map<String, dynamic> json) => Data519(
  releases: (json['releases'] as List<dynamic>)
      .map((e) => Releases.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data519ToJson(Data519 instance) => <String, dynamic>{
  'releases': instance.releases,
};
