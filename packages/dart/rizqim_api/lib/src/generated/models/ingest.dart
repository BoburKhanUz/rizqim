// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'ingest.g.dart';

@JsonSerializable()
class Ingest {
  const Ingest({
    required this.token,
    required this.expiresAt,
    required this.url,
  });

  factory Ingest.fromJson(Map<String, Object?> json) => _$IngestFromJson(json);

  final String token;
  @JsonKey(name: 'expires_at')
  final String expiresAt;
  final String url;

  Map<String, Object?> toJson() => _$IngestToJson(this);
}
