// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data68.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data68 _$Data68FromJson(Map<String, dynamic> json) => Data68(
  results: (json['results'] as List<dynamic>)
      .map((e) => Results2.fromJson(e as Map<String, dynamic>))
      .toList(),
  rev: json['rev'] as String,
  serverTime: json['server_time'] as String,
);

Map<String, dynamic> _$Data68ToJson(Data68 instance) => <String, dynamic>{
  'results': instance.results,
  'rev': instance.rev,
  'server_time': instance.serverTime,
};
