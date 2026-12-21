// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data354.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data354 _$Data354FromJson(Map<String, dynamic> json) => Data354(
  releases: (json['releases'] as List<dynamic>)
      .map((e) => Releases.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data354ToJson(Data354 instance) => <String, dynamic>{
  'releases': instance.releases,
};
