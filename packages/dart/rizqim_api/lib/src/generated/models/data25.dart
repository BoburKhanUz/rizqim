// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'user.dart';
import 'device.dart';
import 'deletion.dart';

part 'data25.g.dart';

@JsonSerializable()
class Data25 {
  const Data25({
    required this.token,
    required this.tokenExpiresAt,
    required this.refreshToken,
    required this.refreshTokenExpiresAt,
    required this.user,
    required this.store,
    required this.smsVerificationRequired,
    required this.isNewUser,
    required this.device,
    required this.deletion,
  });

  factory Data25.fromJson(Map<String, Object?> json) => _$Data25FromJson(json);

  final String token;
  @JsonKey(name: 'token_expires_at')
  final String tokenExpiresAt;
  @JsonKey(name: 'refresh_token')
  final String refreshToken;
  @JsonKey(name: 'refresh_token_expires_at')
  final String refreshTokenExpiresAt;
  final User user;
  final dynamic store;
  @JsonKey(name: 'sms_verification_required')
  final bool smsVerificationRequired;
  @JsonKey(name: 'is_new_user')
  final bool isNewUser;
  final Device device;
  final Deletion? deletion;

  Map<String, Object?> toJson() => _$Data25ToJson(this);
}
