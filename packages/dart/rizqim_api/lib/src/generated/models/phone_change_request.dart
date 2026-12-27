// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'phone_change_request.g.dart';

/// The body of POST /me/phone-change (PHASE9 plan 6.1, route 7).
@JsonSerializable()
class PhoneChangeRequest {
  const PhoneChangeRequest({required this.newPhone});

  factory PhoneChangeRequest.fromJson(Map<String, Object?> json) =>
      _$PhoneChangeRequestFromJson(json);

  /// The new phone, +998 and nine digits.
  @JsonKey(name: 'new_phone')
  final String newPhone;

  Map<String, Object?> toJson() => _$PhoneChangeRequestToJson(this);
}
