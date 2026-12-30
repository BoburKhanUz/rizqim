// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data491.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data491 _$Data491FromJson(Map<String, dynamic> json) => Data491(
  releases: (json['releases'] as List<dynamic>)
      .map((e) => Releases.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data491ToJson(Data491 instance) => <String, dynamic>{
  'releases': instance.releases,
};
