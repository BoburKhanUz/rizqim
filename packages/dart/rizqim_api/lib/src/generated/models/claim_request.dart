// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'claim_request_answer.dart';

part 'claim_request.g.dart';

/// The body of POST /auth/phone/claim (PHASE9 plan 6.1, route 4).
@JsonSerializable()
class ClaimRequest {
  const ClaimRequest({required this.claimToken, required this.answer});

  factory ClaimRequest.fromJson(Map<String, Object?> json) =>
      _$ClaimRequestFromJson(json);

  /// The `claim_token` of the 202 `existing_account` answer or of an approved approval.
  @JsonKey(name: 'claim_token')
  final String claimToken;

  /// `mine`: sign in to the existing account. `not_mine`: a new, empty account for this phone.
  final ClaimRequestAnswer answer;

  Map<String, Object?> toJson() => _$ClaimRequestToJson(this);
}
