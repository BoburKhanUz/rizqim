// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data409.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data409 _$Data409FromJson(Map<String, dynamic> json) => Data409(
  releases: (json['releases'] as List<dynamic>)
      .map((e) => Releases.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data409ToJson(Data409 instance) => <String, dynamic>{
  'releases': instance.releases,
};
