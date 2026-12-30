// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'v1_pos_shifts_uuid_close_request_body.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

V1PosShiftsUuidCloseRequestBody _$V1PosShiftsUuidCloseRequestBodyFromJson(
  Map<String, dynamic> json,
) => V1PosShiftsUuidCloseRequestBody(
  countedBreakdown: (json['counted_breakdown'] as List<dynamic>)
      .map((e) => (e as num).toInt())
      .toList(),
  force: json['force'] as bool?,
  acceptUnreceipted: json['accept_unreceipted'] as bool?,
  acceptedCount: (json['accepted_count'] as num?)?.toInt(),
  reason: json['reason'] as String?,
  approvalToken: json['approval_token'] as String?,
  bankTerminal: json['bank_terminal'] == null
      ? null
      : BankTerminal3.fromJson(json['bank_terminal'] as Map<String, dynamic>),
);

Map<String, dynamic> _$V1PosShiftsUuidCloseRequestBodyToJson(
  V1PosShiftsUuidCloseRequestBody instance,
) => <String, dynamic>{
  'counted_breakdown': instance.countedBreakdown,
  'force': instance.force,
  'accept_unreceipted': instance.acceptUnreceipted,
  'accepted_count': instance.acceptedCount,
  'reason': instance.reason,
  'approval_token': instance.approvalToken,
  'bank_terminal': instance.bankTerminal,
};
