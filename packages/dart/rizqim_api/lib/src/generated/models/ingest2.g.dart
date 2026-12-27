// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'ingest2.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Ingest2 _$Ingest2FromJson(Map<String, dynamic> json) => Ingest2(
  token: json['token'] as String,
  expiresAt: json['expires_at'] as String,
  url: json['url'] as String,
);

Map<String, dynamic> _$Ingest2ToJson(Ingest2 instance) => <String, dynamic>{
  'token': instance.token,
  'expires_at': instance.expiresAt,
  'url': instance.url,
};
