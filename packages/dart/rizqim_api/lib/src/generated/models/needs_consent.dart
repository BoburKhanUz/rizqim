// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'needs_consent.g.dart';

@JsonSerializable()
class NeedsConsent {
  const NeedsConsent({required this.version, required this.text});

  factory NeedsConsent.fromJson(Map<String, Object?> json) =>
      _$NeedsConsentFromJson(json);

  final String version;
  final String text;

  Map<String, Object?> toJson() => _$NeedsConsentToJson(this);
}
