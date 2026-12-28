// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'dispatch_cash_charge_request.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

DispatchCashChargeRequest _$DispatchCashChargeRequestFromJson(
  Map<String, dynamic> json,
) => DispatchCashChargeRequest(
  amount: json['amount'] as String,
  reason: json['reason'] as String,
  orderUuid: json['order_uuid'] as String?,
);

Map<String, dynamic> _$DispatchCashChargeRequestToJson(
  DispatchCashChargeRequest instance,
) => <String, dynamic>{
  'amount': instance.amount,
  'reason': instance.reason,
  'order_uuid': instance.orderUuid,
};
