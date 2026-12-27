// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'tenders.dart';

part 'v1_pos_bills_uuid_payments_request_body.g.dart';

@JsonSerializable()
class V1PosBillsUuidPaymentsRequestBody {
  const V1PosBillsUuidPaymentsRequestBody({
    required this.tenders,
    this.tipStaffId,
    this.tipApprovalToken,
    this.approvalToken,
    this.shiftUuid,
    this.version,
  });

  factory V1PosBillsUuidPaymentsRequestBody.fromJson(
    Map<String, Object?> json,
  ) => _$V1PosBillsUuidPaymentsRequestBodyFromJson(json);

  /// Present, and empty only for a bill with nothing to pay (a 100% discount: settled as complimentary)
  final List<Tenders> tenders;
  @JsonKey(name: 'tip_staff_id')
  final int? tipStaffId;
  @JsonKey(name: 'tip_approval_token')
  final String? tipApprovalToken;
  @JsonKey(name: 'approval_token')
  final String? approvalToken;
  @JsonKey(name: 'shift_uuid')
  final String? shiftUuid;
  final int? version;

  Map<String, Object?> toJson() =>
      _$V1PosBillsUuidPaymentsRequestBodyToJson(this);
}
