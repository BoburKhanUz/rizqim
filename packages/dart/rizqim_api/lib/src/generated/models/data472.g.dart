// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data472.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data472 _$Data472FromJson(Map<String, dynamic> json) => Data472(
  releases: (json['releases'] as List<dynamic>)
      .map((e) => Releases.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data472ToJson(Data472 instance) => <String, dynamic>{
  'releases': instance.releases,
};
