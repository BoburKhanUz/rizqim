// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data473.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data473 _$Data473FromJson(Map<String, dynamic> json) => Data473(
  releases: (json['releases'] as List<dynamic>)
      .map((e) => Releases.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data473ToJson(Data473 instance) => <String, dynamic>{
  'releases': instance.releases,
};
