// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data488.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data488 _$Data488FromJson(Map<String, dynamic> json) => Data488(
  releases: (json['releases'] as List<dynamic>)
      .map((e) => Releases.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data488ToJson(Data488 instance) => <String, dynamic>{
  'releases': instance.releases,
};
