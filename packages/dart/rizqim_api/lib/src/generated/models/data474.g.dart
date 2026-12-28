// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data474.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data474 _$Data474FromJson(Map<String, dynamic> json) => Data474(
  releases: (json['releases'] as List<dynamic>)
      .map((e) => Releases.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data474ToJson(Data474 instance) => <String, dynamic>{
  'releases': instance.releases,
};
