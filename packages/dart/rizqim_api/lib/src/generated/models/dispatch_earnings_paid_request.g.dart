// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'dispatch_earnings_paid_request.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

DispatchEarningsPaidRequest _$DispatchEarningsPaidRequestFromJson(
  Map<String, dynamic> json,
) => DispatchEarningsPaidRequest(
  from: DateTime.parse(json['from'] as String),
  to: DateTime.parse(json['to'] as String),
  amount: json['amount'] as String,
);

Map<String, dynamic> _$DispatchEarningsPaidRequestToJson(
  DispatchEarningsPaidRequest instance,
) => <String, dynamic>{
  'from': instance.from.toIso8601String(),
  'to': instance.to.toIso8601String(),
  'amount': instance.amount,
};
