// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'dispatch_cash_receive_request.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

DispatchCashReceiveRequest _$DispatchCashReceiveRequestFromJson(
  Map<String, dynamic> json,
) => DispatchCashReceiveRequest(
  countedAmount: json['counted_amount'] as String,
  note: json['note'] as String?,
);

Map<String, dynamic> _$DispatchCashReceiveRequestToJson(
  DispatchCashReceiveRequest instance,
) => <String, dynamic>{
  'counted_amount': instance.countedAmount,
  'note': instance.note,
};
