// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'consent.g.dart';

@JsonSerializable()
class Consent {
  const Consent({required this.askedAt, required this.givenAt});

  factory Consent.fromJson(Map<String, Object?> json) =>
      _$ConsentFromJson(json);

  @JsonKey(name: 'asked_at')
  final String? askedAt;
  @JsonKey(name: 'given_at')
  final String? givenAt;

  Map<String, Object?> toJson() => _$ConsentToJson(this);
}
