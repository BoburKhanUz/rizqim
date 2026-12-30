// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data504.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data504 _$Data504FromJson(Map<String, dynamic> json) => Data504(
  releases: (json['releases'] as List<dynamic>)
      .map((e) => Releases.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data504ToJson(Data504 instance) => <String, dynamic>{
  'releases': instance.releases,
};
