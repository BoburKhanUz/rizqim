// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data447.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data447 _$Data447FromJson(Map<String, dynamic> json) => Data447(
  releases: (json['releases'] as List<dynamic>)
      .map((e) => Releases.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data447ToJson(Data447 instance) => <String, dynamic>{
  'releases': instance.releases,
};
