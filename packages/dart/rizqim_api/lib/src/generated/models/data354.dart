// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'approved_by6.dart';

part 'data354.g.dart';

@JsonSerializable()
class Data354 {
  const Data354({
    required this.token,
    required this.permission,
    required this.expiresAt,
    required this.approvedBy,
  });

  factory Data354.fromJson(Map<String, Object?> json) =>
      _$Data354FromJson(json);

  final String token;
  final String permission;
  @JsonKey(name: 'expires_at')
  final String expiresAt;
  @JsonKey(name: 'approved_by')
  final ApprovedBy6 approvedBy;

  Map<String, Object?> toJson() => _$Data354ToJson(this);
}
