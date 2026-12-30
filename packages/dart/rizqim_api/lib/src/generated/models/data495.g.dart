// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data495.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data495 _$Data495FromJson(Map<String, dynamic> json) => Data495(
  releases: (json['releases'] as List<dynamic>)
      .map((e) => Releases.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data495ToJson(Data495 instance) => <String, dynamic>{
  'releases': instance.releases,
};
