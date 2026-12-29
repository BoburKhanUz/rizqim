// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'pos_courier_cash_payout_request.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PosCourierCashPayoutRequest _$PosCourierCashPayoutRequestFromJson(
  Map<String, dynamic> json,
) => PosCourierCashPayoutRequest(
  amount: json['amount'] as String,
  shiftUuid: json['shift_uuid'] as String,
  note: json['note'] as String?,
  approvalToken: json['approval_token'] as String?,
);

Map<String, dynamic> _$PosCourierCashPayoutRequestToJson(
  PosCourierCashPayoutRequest instance,
) => <String, dynamic>{
  'amount': instance.amount,
  'shift_uuid': instance.shiftUuid,
  'note': instance.note,
  'approval_token': instance.approvalToken,
};
