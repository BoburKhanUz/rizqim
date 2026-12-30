// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data416.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data416 _$Data416FromJson(Map<String, dynamic> json) => Data416(
  handoverUuid: json['handover_uuid'] as String,
  cashMovementUuid: json['cash_movement_uuid'] as String,
  balance: json['balance'] as String,
);

Map<String, dynamic> _$Data416ToJson(Data416 instance) => <String, dynamic>{
  'handover_uuid': instance.handoverUuid,
  'cash_movement_uuid': instance.cashMovementUuid,
  'balance': instance.balance,
};
