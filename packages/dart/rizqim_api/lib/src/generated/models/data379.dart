// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'data379.g.dart';

@JsonSerializable()
class Data379 {
  const Data379({
    required this.phone,
    required this.expiresIn,
    required this.resendIn,
  });

  factory Data379.fromJson(Map<String, Object?> json) =>
      _$Data379FromJson(json);

  final String phone;
  @JsonKey(name: 'expires_in')
  final int expiresIn;
  @JsonKey(name: 'resend_in')
  final int resendIn;

  Map<String, Object?> toJson() => _$Data379ToJson(this);
}
