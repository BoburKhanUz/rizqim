// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'status7.dart';
import 'reason2.dart';
import 'expect_status.dart';
import 'refund.dart';

part 'v1_staff_orders_uuid_status_request_body.g.dart';

@JsonSerializable()
class V1StaffOrdersUuidStatusRequestBody {
  const V1StaffOrdersUuidStatusRequestBody({
    required this.status,
    this.reason,
    this.note,
    this.expectStatus,
    this.refund,
    this.paidAmount,
  });

  factory V1StaffOrdersUuidStatusRequestBody.fromJson(
    Map<String, Object?> json,
  ) => _$V1StaffOrdersUuidStatusRequestBodyFromJson(json);

  final Status7 status;
  final Reason2? reason;
  final String? note;
  @JsonKey(name: 'expect_status')
  final ExpectStatus? expectStatus;
  final Refund? refund;
  @JsonKey(name: 'paid_amount')
  final String? paidAmount;

  Map<String, Object?> toJson() =>
      _$V1StaffOrdersUuidStatusRequestBodyToJson(this);
}
