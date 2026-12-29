// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data464.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data464 _$Data464FromJson(Map<String, dynamic> json) => Data464(
  releases: (json['releases'] as List<dynamic>)
      .map((e) => Releases.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data464ToJson(Data464 instance) => <String, dynamic>{
  'releases': instance.releases,
};
