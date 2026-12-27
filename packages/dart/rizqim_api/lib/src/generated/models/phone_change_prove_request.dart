// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'phone_change_prove_request.g.dart';

/// The body of POST /me/phone-change/prove (PHASE9 plan 6.1, route 8).
@JsonSerializable()
class PhoneChangeProveRequest {
  const PhoneChangeProveRequest({required this.changeToken, this.code});

  factory PhoneChangeProveRequest.fromJson(Map<String, Object?> json) =>
      _$PhoneChangeProveRequestFromJson(json);

  @JsonKey(name: 'change_token')
  final String changeToken;

  /// The SMS code of the old phone (method `old_phone`); left out while the bot's answer is awaited (method `telegram`).
  final String? code;

  Map<String, Object?> toJson() => _$PhoneChangeProveRequestToJson(this);
}
