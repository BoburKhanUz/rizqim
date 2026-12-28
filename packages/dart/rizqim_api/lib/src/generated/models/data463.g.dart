// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data463.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data463 _$Data463FromJson(Map<String, dynamic> json) => Data463(
  releases: (json['releases'] as List<dynamic>)
      .map((e) => Releases.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data463ToJson(Data463 instance) => <String, dynamic>{
  'releases': instance.releases,
};
