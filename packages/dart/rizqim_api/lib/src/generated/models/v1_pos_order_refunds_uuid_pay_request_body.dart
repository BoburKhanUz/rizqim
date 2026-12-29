// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'v1_pos_order_refunds_uuid_pay_request_body.g.dart';

@JsonSerializable()
class V1PosOrderRefundsUuidPayRequestBody {
  const V1PosOrderRefundsUuidPayRequestBody({
    required this.shiftUuid,
    required this.amount,
    this.approvalToken,
  });

  factory V1PosOrderRefundsUuidPayRequestBody.fromJson(
    Map<String, Object?> json,
  ) => _$V1PosOrderRefundsUuidPayRequestBodyFromJson(json);

  @JsonKey(name: 'shift_uuid')
  final String shiftUuid;
  final num amount;
  @JsonKey(name: 'approval_token')
  final String? approvalToken;

  Map<String, Object?> toJson() =>
      _$V1PosOrderRefundsUuidPayRequestBodyToJson(this);
}
