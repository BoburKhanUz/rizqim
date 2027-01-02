// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'agent.dart';
import 'needs_consent.dart';

part 'data16.g.dart';

@JsonSerializable()
class Data16 {
  const Data16({
    required this.token,
    required this.expiresAt,
    required this.agent,
    required this.needsConsent,
  });

  factory Data16.fromJson(Map<String, Object?> json) => _$Data16FromJson(json);

  final String? token;
  @JsonKey(name: 'expires_at')
  final String? expiresAt;
  final Agent? agent;
  @JsonKey(name: 'needs_consent')
  final NeedsConsent? needsConsent;

  Map<String, Object?> toJson() => _$Data16ToJson(this);
}
