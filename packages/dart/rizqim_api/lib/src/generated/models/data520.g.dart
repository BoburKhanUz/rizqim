// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data520.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data520 _$Data520FromJson(Map<String, dynamic> json) => Data520(
  releases: (json['releases'] as List<dynamic>)
      .map((e) => Releases.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data520ToJson(Data520 instance) => <String, dynamic>{
  'releases': instance.releases,
};
