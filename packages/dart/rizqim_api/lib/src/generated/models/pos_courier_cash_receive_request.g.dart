// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'pos_courier_cash_receive_request.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PosCourierCashReceiveRequest _$PosCourierCashReceiveRequestFromJson(
  Map<String, dynamic> json,
) => PosCourierCashReceiveRequest(
  countedAmount: json['counted_amount'] as String,
  shiftUuid: json['shift_uuid'] as String,
  note: json['note'] as String?,
  approvalToken: json['approval_token'] as String?,
);

Map<String, dynamic> _$PosCourierCashReceiveRequestToJson(
  PosCourierCashReceiveRequest instance,
) => <String, dynamic>{
  'counted_amount': instance.countedAmount,
  'shift_uuid': instance.shiftUuid,
  'note': instance.note,
  'approval_token': instance.approvalToken,
};
