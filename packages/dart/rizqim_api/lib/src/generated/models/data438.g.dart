// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data438.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data438 _$Data438FromJson(Map<String, dynamic> json) => Data438(
  handoverUuid: json['handover_uuid'] as String,
  cashMovementUuid: json['cash_movement_uuid'] as String,
  balance: json['balance'] as String,
  held: json['held'] as String,
);

Map<String, dynamic> _$Data438ToJson(Data438 instance) => <String, dynamic>{
  'handover_uuid': instance.handoverUuid,
  'cash_movement_uuid': instance.cashMovementUuid,
  'balance': instance.balance,
  'held': instance.held,
};
