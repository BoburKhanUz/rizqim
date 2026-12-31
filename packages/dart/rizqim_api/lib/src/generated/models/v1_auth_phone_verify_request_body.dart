// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'device6.dart';
import 'account.dart';
import 'channel3.dart';

part 'v1_auth_phone_verify_request_body.g.dart';

@JsonSerializable()
class V1AuthPhoneVerifyRequestBody {
  const V1AuthPhoneVerifyRequestBody({
    required this.phone,
    required this.code,
    this.device,
    this.account,
    this.fleet,
    this.channel,
  });

  factory V1AuthPhoneVerifyRequestBody.fromJson(Map<String, Object?> json) =>
      _$V1AuthPhoneVerifyRequestBodyFromJson(json);

  final Device6? device;
  final String phone;
  final String code;
  final Account? account;
  final bool? fleet;
  final Channel3? channel;

  Map<String, Object?> toJson() => _$V1AuthPhoneVerifyRequestBodyToJson(this);
}
