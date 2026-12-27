// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'approval_request.g.dart';

/// The body of POST /auth/phone/approval and POST /auth/phone/approval/decline (PHASE9 plan 6.1, routes 2 and 3).
@JsonSerializable()
class ApprovalRequest {
  const ApprovalRequest({required this.approvalToken});

  factory ApprovalRequest.fromJson(Map<String, Object?> json) =>
      _$ApprovalRequestFromJson(json);

  /// The `approval_token` of the 202 `approval_required` answer of POST /auth/phone/verify.
  @JsonKey(name: 'approval_token')
  final String approvalToken;

  Map<String, Object?> toJson() => _$ApprovalRequestToJson(this);
}
