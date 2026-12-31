// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data445.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data445 _$Data445FromJson(Map<String, dynamic> json) => Data445(
  handoverUuid: json['handover_uuid'] as String,
  cashMovementUuid: json['cash_movement_uuid'] as String,
  balance: json['balance'] as String,
  held: json['held'] as String,
);

Map<String, dynamic> _$Data445ToJson(Data445 instance) => <String, dynamic>{
  'handover_uuid': instance.handoverUuid,
  'cash_movement_uuid': instance.cashMovementUuid,
  'balance': instance.balance,
  'held': instance.held,
};
