// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data484.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data484 _$Data484FromJson(Map<String, dynamic> json) => Data484(
  releases: (json['releases'] as List<dynamic>)
      .map((e) => Releases.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data484ToJson(Data484 instance) => <String, dynamic>{
  'releases': instance.releases,
};
