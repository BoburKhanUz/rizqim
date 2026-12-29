// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'v1_pos_shifts_uuid_opening_request_body.g.dart';

@JsonSerializable()
class V1PosShiftsUuidOpeningRequestBody {
  const V1PosShiftsUuidOpeningRequestBody({
    required this.openingCash,
    this.openingReason,
    this.note,
    this.approvalToken,
  });

  factory V1PosShiftsUuidOpeningRequestBody.fromJson(
    Map<String, Object?> json,
  ) => _$V1PosShiftsUuidOpeningRequestBodyFromJson(json);

  @JsonKey(name: 'opening_cash')
  final num openingCash;
  @JsonKey(name: 'opening_reason')
  final String? openingReason;
  final String? note;
  @JsonKey(name: 'approval_token')
  final String? approvalToken;

  Map<String, Object?> toJson() =>
      _$V1PosShiftsUuidOpeningRequestBodyToJson(this);
}
