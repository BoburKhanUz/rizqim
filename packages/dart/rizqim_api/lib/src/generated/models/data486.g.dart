// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data486.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data486 _$Data486FromJson(Map<String, dynamic> json) => Data486(
  releases: (json['releases'] as List<dynamic>)
      .map((e) => Releases.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data486ToJson(Data486 instance) => <String, dynamic>{
  'releases': instance.releases,
};
