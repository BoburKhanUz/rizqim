// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data451.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data451 _$Data451FromJson(Map<String, dynamic> json) => Data451(
  releases: (json['releases'] as List<dynamic>)
      .map((e) => Releases.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data451ToJson(Data451 instance) => <String, dynamic>{
  'releases': instance.releases,
};
