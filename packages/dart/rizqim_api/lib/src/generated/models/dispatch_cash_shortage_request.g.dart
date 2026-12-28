// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'dispatch_cash_shortage_request.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

DispatchCashShortageRequest _$DispatchCashShortageRequestFromJson(
  Map<String, dynamic> json,
) => DispatchCashShortageRequest(
  amount: json['amount'] as String,
  reason: json['reason'] as String,
);

Map<String, dynamic> _$DispatchCashShortageRequestToJson(
  DispatchCashShortageRequest instance,
) => <String, dynamic>{'amount': instance.amount, 'reason': instance.reason};
