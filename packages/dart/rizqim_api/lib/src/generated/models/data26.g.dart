// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data26.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data26 _$Data26FromJson(Map<String, dynamic> json) => Data26(
  results: (json['results'] as List<dynamic>)
      .map((e) => Results.fromJson(e as Map<String, dynamic>))
      .toList(),
  rev: json['rev'] as String,
  serverTime: json['server_time'] as String,
);

Map<String, dynamic> _$Data26ToJson(Data26 instance) => <String, dynamic>{
  'results': instance.results,
  'rev': instance.rev,
  'server_time': instance.serverTime,
};
