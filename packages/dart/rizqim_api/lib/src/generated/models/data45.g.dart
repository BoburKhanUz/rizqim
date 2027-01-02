// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data45.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data45 _$Data45FromJson(Map<String, dynamic> json) => Data45(
  results: (json['results'] as List<dynamic>)
      .map((e) => Results.fromJson(e as Map<String, dynamic>))
      .toList(),
  rev: json['rev'] as String,
  serverTime: json['server_time'] as String,
);

Map<String, dynamic> _$Data45ToJson(Data45 instance) => <String, dynamic>{
  'results': instance.results,
  'rev': instance.rev,
  'server_time': instance.serverTime,
};
