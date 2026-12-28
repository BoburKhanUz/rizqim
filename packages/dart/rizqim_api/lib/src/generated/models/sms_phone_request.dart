// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'sms_phone_request.g.dart';

/// POST /partner/alert-settings/sms-phones: send a code to a number to add. The same body again: another code.
@JsonSerializable()
class SmsPhoneRequest {
  const SmsPhoneRequest({required this.branchId, required this.phone});

  factory SmsPhoneRequest.fromJson(Map<String, Object?> json) =>
      _$SmsPhoneRequestFromJson(json);

  @JsonKey(name: 'branch_id')
  final int branchId;

  /// `+998` and nine digits.
  final String phone;

  Map<String, Object?> toJson() => _$SmsPhoneRequestToJson(this);
}
