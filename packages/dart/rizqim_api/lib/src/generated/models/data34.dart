// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'data34.g.dart';

@JsonSerializable()
class Data34 {
  const Data34({
    required this.changeToken,
    required this.method,
    required this.expiresIn,
    this.matchCode,
  });

  factory Data34.fromJson(Map<String, Object?> json) => _$Data34FromJson(json);

  @JsonKey(name: 'change_token')
  final String changeToken;
  final String method;
  @JsonKey(name: 'match_code')
  final String? matchCode;
  @JsonKey(name: 'expires_in')
  final int expiresIn;

  Map<String, Object?> toJson() => _$Data34ToJson(this);
}
