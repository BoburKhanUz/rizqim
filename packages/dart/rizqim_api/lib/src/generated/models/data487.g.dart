// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data487.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data487 _$Data487FromJson(Map<String, dynamic> json) => Data487(
  releases: (json['releases'] as List<dynamic>)
      .map((e) => Releases.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data487ToJson(Data487 instance) => <String, dynamic>{
  'releases': instance.releases,
};
