// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'confirm_sms_phone_request.g.dart';

/// POST /partner/alert-settings/sms-phones/confirm: the code the number's owner received.
@JsonSerializable()
class ConfirmSmsPhoneRequest {
  const ConfirmSmsPhoneRequest({
    required this.branchId,
    required this.phone,
    required this.code,
  });

  factory ConfirmSmsPhoneRequest.fromJson(Map<String, Object?> json) =>
      _$ConfirmSmsPhoneRequestFromJson(json);

  @JsonKey(name: 'branch_id')
  final int branchId;

  /// The number the code was sent to, whole: nothing of it was kept but the code.
  final String phone;

  /// Six digits.
  final String code;

  Map<String, Object?> toJson() => _$ConfirmSmsPhoneRequestToJson(this);
}
