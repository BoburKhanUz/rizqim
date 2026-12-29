// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'v1_pos_shifts_uuid_opening_request_body.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

V1PosShiftsUuidOpeningRequestBody _$V1PosShiftsUuidOpeningRequestBodyFromJson(
  Map<String, dynamic> json,
) => V1PosShiftsUuidOpeningRequestBody(
  openingCash: json['opening_cash'] as num,
  openingReason: json['opening_reason'] as String?,
  note: json['note'] as String?,
  approvalToken: json['approval_token'] as String?,
);

Map<String, dynamic> _$V1PosShiftsUuidOpeningRequestBodyToJson(
  V1PosShiftsUuidOpeningRequestBody instance,
) => <String, dynamic>{
  'opening_cash': instance.openingCash,
  'opening_reason': instance.openingReason,
  'note': instance.note,
  'approval_token': instance.approvalToken,
};
