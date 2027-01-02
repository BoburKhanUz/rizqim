// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'user.dart';
import 'store.dart';
import 'device5.dart';
import 'deletion4.dart';

part 'data29.g.dart';

@JsonSerializable()
class Data29 {
  const Data29({
    required this.token,
    required this.user,
    required this.store,
    required this.smsVerificationRequired,
    required this.isNewUser,
    this.tokenExpiresAt,
    this.refreshToken,
    this.refreshTokenExpiresAt,
    this.device,
    this.deletion,
  });

  factory Data29.fromJson(Map<String, Object?> json) => _$Data29FromJson(json);

  final String token;
  final User user;
  final Store? store;
  @JsonKey(name: 'sms_verification_required')
  final bool smsVerificationRequired;
  @JsonKey(name: 'is_new_user')
  final bool isNewUser;
  @JsonKey(name: 'token_expires_at')
  final String? tokenExpiresAt;
  @JsonKey(name: 'refresh_token')
  final String? refreshToken;
  @JsonKey(name: 'refresh_token_expires_at')
  final String? refreshTokenExpiresAt;
  final Device5? device;
  final Deletion4? deletion;

  Map<String, Object?> toJson() => _$Data29ToJson(this);
}
