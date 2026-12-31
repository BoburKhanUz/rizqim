// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data432.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data432 _$Data432FromJson(Map<String, dynamic> json) => Data432(
  handoverUuid: json['handover_uuid'] as String,
  cashMovementUuid: json['cash_movement_uuid'] as String,
  balance: json['balance'] as String,
  held: json['held'] as String,
);

Map<String, dynamic> _$Data432ToJson(Data432 instance) => <String, dynamic>{
  'handover_uuid': instance.handoverUuid,
  'cash_movement_uuid': instance.cashMovementUuid,
  'balance': instance.balance,
  'held': instance.held,
};
