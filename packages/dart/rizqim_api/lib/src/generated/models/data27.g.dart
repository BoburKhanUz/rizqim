// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data27.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data27 _$Data27FromJson(Map<String, dynamic> json) => Data27(
  results: (json['results'] as List<dynamic>)
      .map((e) => Results.fromJson(e as Map<String, dynamic>))
      .toList(),
  rev: json['rev'] as String,
  serverTime: json['server_time'] as String,
);

Map<String, dynamic> _$Data27ToJson(Data27 instance) => <String, dynamic>{
  'results': instance.results,
  'rev': instance.rev,
  'server_time': instance.serverTime,
};
