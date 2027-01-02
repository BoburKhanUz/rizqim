// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data463.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data463 _$Data463FromJson(Map<String, dynamic> json) => Data463(
  handoverUuid: json['handover_uuid'] as String,
  cashMovementUuid: json['cash_movement_uuid'] as String,
  balance: json['balance'] as String,
);

Map<String, dynamic> _$Data463ToJson(Data463 instance) => <String, dynamic>{
  'handover_uuid': instance.handoverUuid,
  'cash_movement_uuid': instance.cashMovementUuid,
  'balance': instance.balance,
};
