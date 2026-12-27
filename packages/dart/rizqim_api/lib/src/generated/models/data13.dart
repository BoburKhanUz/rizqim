// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'store.dart';
import 'start.dart';
import 'deletion5.dart';
import 'device8.dart';

part 'data13.g.dart';

@JsonSerializable()
class Data13 {
  const Data13({
    required this.token,
    required this.user,
    required this.store,
    required this.smsVerificationRequired,
    required this.start,
    this.deletion,
    this.tokenExpiresAt,
    this.refreshToken,
    this.refreshTokenExpiresAt,
    this.device,
  });

  factory Data13.fromJson(Map<String, Object?> json) => _$Data13FromJson(json);

  final String token;
  final dynamic user;
  final Store? store;
  @JsonKey(name: 'sms_verification_required')
  final bool smsVerificationRequired;
  final Start start;
  final Deletion5? deletion;
  @JsonKey(name: 'token_expires_at')
  final String? tokenExpiresAt;
  @JsonKey(name: 'refresh_token')
  final String? refreshToken;
  @JsonKey(name: 'refresh_token_expires_at')
  final String? refreshTokenExpiresAt;
  final Device8? device;

  Map<String, Object?> toJson() => _$Data13ToJson(this);
}
