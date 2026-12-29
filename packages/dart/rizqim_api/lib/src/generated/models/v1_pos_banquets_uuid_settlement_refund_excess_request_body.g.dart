// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'v1_pos_banquets_uuid_settlement_refund_excess_request_body.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

V1PosBanquetsUuidSettlementRefundExcessRequestBody
_$V1PosBanquetsUuidSettlementRefundExcessRequestBodyFromJson(
  Map<String, dynamic> json,
) => V1PosBanquetsUuidSettlementRefundExcessRequestBody(
  approvalToken: json['approval_token'] as String?,
  cashShortOk: json['cash_short_ok'] as bool?,
);

Map<String, dynamic> _$V1PosBanquetsUuidSettlementRefundExcessRequestBodyToJson(
  V1PosBanquetsUuidSettlementRefundExcessRequestBody instance,
) => <String, dynamic>{
  'approval_token': instance.approvalToken,
  'cash_short_ok': instance.cashShortOk,
};
