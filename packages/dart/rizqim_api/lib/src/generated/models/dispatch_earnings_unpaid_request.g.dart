// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'dispatch_earnings_unpaid_request.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

DispatchEarningsUnpaidRequest _$DispatchEarningsUnpaidRequestFromJson(
  Map<String, dynamic> json,
) => DispatchEarningsUnpaidRequest(
  paidAt: DateTime.parse(json['paid_at'] as String),
  amount: json['amount'] as String,
  reason: json['reason'] as String,
);

Map<String, dynamic> _$DispatchEarningsUnpaidRequestToJson(
  DispatchEarningsUnpaidRequest instance,
) => <String, dynamic>{
  'paid_at': instance.paidAt.toIso8601String(),
  'amount': instance.amount,
  'reason': instance.reason,
};
