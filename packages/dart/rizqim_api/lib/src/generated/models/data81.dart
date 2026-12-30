// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'data81.g.dart';

@JsonSerializable()
class Data81 {
  const Data81({
    required this.changeToken,
    required this.method,
    required this.expiresIn,
    this.matchCode,
  });

  factory Data81.fromJson(Map<String, Object?> json) => _$Data81FromJson(json);

  @JsonKey(name: 'change_token')
  final String changeToken;
  final String method;
  @JsonKey(name: 'match_code')
  final String? matchCode;
  @JsonKey(name: 'expires_in')
  final int expiresIn;

  Map<String, Object?> toJson() => _$Data81ToJson(this);
}
