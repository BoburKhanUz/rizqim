// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'ingest.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Ingest _$IngestFromJson(Map<String, dynamic> json) => Ingest(
  token: json['token'] as String,
  expiresAt: json['expires_at'] as String,
  url: json['url'] as String,
);

Map<String, dynamic> _$IngestToJson(Ingest instance) => <String, dynamic>{
  'token': instance.token,
  'expires_at': instance.expiresAt,
  'url': instance.url,
};
