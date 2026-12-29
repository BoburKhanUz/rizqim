// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'dispatch_cash_payout_request.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

DispatchCashPayoutRequest _$DispatchCashPayoutRequestFromJson(
  Map<String, dynamic> json,
) => DispatchCashPayoutRequest(
  amount: json['amount'] as String,
  note: json['note'] as String?,
);

Map<String, dynamic> _$DispatchCashPayoutRequestToJson(
  DispatchCashPayoutRequest instance,
) => <String, dynamic>{'amount': instance.amount, 'note': instance.note};
