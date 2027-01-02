// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data87.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data87 _$Data87FromJson(Map<String, dynamic> json) => Data87(
  results: (json['results'] as List<dynamic>)
      .map((e) => Results2.fromJson(e as Map<String, dynamic>))
      .toList(),
  rev: json['rev'] as String,
  serverTime: json['server_time'] as String,
);

Map<String, dynamic> _$Data87ToJson(Data87 instance) => <String, dynamic>{
  'results': instance.results,
  'rev': instance.rev,
  'server_time': instance.serverTime,
};
