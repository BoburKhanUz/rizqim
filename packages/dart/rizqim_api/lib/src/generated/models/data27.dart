// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'user.dart';
import 'store.dart';
import 'device3.dart';
import 'deletion3.dart';

part 'data27.g.dart';

@JsonSerializable()
class Data27 {
  const Data27({
    required this.token,
    required this.user,
    required this.store,
    required this.smsVerificationRequired,
    required this.isNewUser,
    required this.tokenExpiresAt,
    required this.refreshToken,
    required this.refreshTokenExpiresAt,
    required this.device,
    this.deletion,
  });

  factory Data27.fromJson(Map<String, Object?> json) => _$Data27FromJson(json);

  final String token;
  final User user;
  final Store? store;
  @JsonKey(name: 'sms_verification_required')
  final bool smsVerificationRequired;
  @JsonKey(name: 'is_new_user')
  final bool isNewUser;
  @JsonKey(name: 'token_expires_at')
  final String tokenExpiresAt;
  @JsonKey(name: 'refresh_token')
  final String refreshToken;
  @JsonKey(name: 'refresh_token_expires_at')
  final String refreshTokenExpiresAt;
  final Device3 device;
  final Deletion3? deletion;

  Map<String, Object?> toJson() => _$Data27ToJson(this);
}
