// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'dispatch_cash_non_cash_request.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

DispatchCashNonCashRequest _$DispatchCashNonCashRequestFromJson(
  Map<String, dynamic> json,
) => DispatchCashNonCashRequest(
  orderUuid: json['order_uuid'] as String,
  note: json['note'] as String,
);

Map<String, dynamic> _$DispatchCashNonCashRequestToJson(
  DispatchCashNonCashRequest instance,
) => <String, dynamic>{'order_uuid': instance.orderUuid, 'note': instance.note};
