// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'v1_owner_fiscal_receipts_uuid_retry_request_body.g.dart';

@JsonSerializable()
class V1OwnerFiscalReceiptsUuidRetryRequestBody {
  const V1OwnerFiscalReceiptsUuidRetryRequestBody({this.acceptRegimeChange});

  factory V1OwnerFiscalReceiptsUuidRetryRequestBody.fromJson(
    Map<String, Object?> json,
  ) => _$V1OwnerFiscalReceiptsUuidRetryRequestBodyFromJson(json);

  @JsonKey(name: 'accept_regime_change')
  final bool? acceptRegimeChange;

  Map<String, Object?> toJson() =>
      _$V1OwnerFiscalReceiptsUuidRetryRequestBodyToJson(this);
}
