// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data505.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data505 _$Data505FromJson(Map<String, dynamic> json) => Data505(
  releases: (json['releases'] as List<dynamic>)
      .map((e) => Releases.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data505ToJson(Data505 instance) => <String, dynamic>{
  'releases': instance.releases,
};
