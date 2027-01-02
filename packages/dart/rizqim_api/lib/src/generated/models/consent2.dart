// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'consent2.g.dart';

@JsonSerializable()
class Consent2 {
  const Consent2({required this.askedAt, required this.givenAt});

  factory Consent2.fromJson(Map<String, Object?> json) =>
      _$Consent2FromJson(json);

  @JsonKey(name: 'asked_at')
  final String? askedAt;
  @JsonKey(name: 'given_at')
  final String? givenAt;

  Map<String, Object?> toJson() => _$Consent2ToJson(this);
}
