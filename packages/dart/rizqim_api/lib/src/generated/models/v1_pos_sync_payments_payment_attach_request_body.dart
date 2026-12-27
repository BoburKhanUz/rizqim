// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'v1_pos_sync_payments_payment_attach_request_body.g.dart';

@JsonSerializable()
class V1PosSyncPaymentsPaymentAttachRequestBody {
  const V1PosSyncPaymentsPaymentAttachRequestBody({this.billUuid});

  factory V1PosSyncPaymentsPaymentAttachRequestBody.fromJson(
    Map<String, Object?> json,
  ) => _$V1PosSyncPaymentsPaymentAttachRequestBodyFromJson(json);

  @JsonKey(name: 'bill_uuid')
  final String? billUuid;

  Map<String, Object?> toJson() =>
      _$V1PosSyncPaymentsPaymentAttachRequestBodyToJson(this);
}
