// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'phone_change_finish_request.g.dart';

/// The body of POST /me/phone-change/finish (PHASE9 plan 6.1, route 9).
@JsonSerializable()
class PhoneChangeFinishRequest {
  const PhoneChangeFinishRequest({
    required this.changeToken,
    required this.code,
  });

  factory PhoneChangeFinishRequest.fromJson(Map<String, Object?> json) =>
      _$PhoneChangeFinishRequestFromJson(json);

  @JsonKey(name: 'change_token')
  final String changeToken;

  /// The SMS code of the new phone.
  final String code;

  Map<String, Object?> toJson() => _$PhoneChangeFinishRequestToJson(this);
}
