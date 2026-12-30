// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data429.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data429 _$Data429FromJson(Map<String, dynamic> json) => Data429(
  handoverUuid: json['handover_uuid'] as String,
  cashMovementUuid: json['cash_movement_uuid'] as String,
  balance: json['balance'] as String,
);

Map<String, dynamic> _$Data429ToJson(Data429 instance) => <String, dynamic>{
  'handover_uuid': instance.handoverUuid,
  'cash_movement_uuid': instance.cashMovementUuid,
  'balance': instance.balance,
};
