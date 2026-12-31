// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data506.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data506 _$Data506FromJson(Map<String, dynamic> json) => Data506(
  releases: (json['releases'] as List<dynamic>)
      .map((e) => Releases.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data506ToJson(Data506 instance) => <String, dynamic>{
  'releases': instance.releases,
};
