// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data471.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data471 _$Data471FromJson(Map<String, dynamic> json) => Data471(
  releases: (json['releases'] as List<dynamic>)
      .map((e) => Releases.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data471ToJson(Data471 instance) => <String, dynamic>{
  'releases': instance.releases,
};
