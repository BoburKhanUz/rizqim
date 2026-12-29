// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data406.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data406 _$Data406FromJson(Map<String, dynamic> json) => Data406(
  handoverUuid: json['handover_uuid'] as String,
  cashMovementUuid: json['cash_movement_uuid'] as String,
  balance: json['balance'] as String,
);

Map<String, dynamic> _$Data406ToJson(Data406 instance) => <String, dynamic>{
  'handover_uuid': instance.handoverUuid,
  'cash_movement_uuid': instance.cashMovementUuid,
  'balance': instance.balance,
};
