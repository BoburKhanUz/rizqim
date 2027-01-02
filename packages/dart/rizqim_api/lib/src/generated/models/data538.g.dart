// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data538.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data538 _$Data538FromJson(Map<String, dynamic> json) => Data538(
  releases: (json['releases'] as List<dynamic>)
      .map((e) => Releases.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data538ToJson(Data538 instance) => <String, dynamic>{
  'releases': instance.releases,
};
