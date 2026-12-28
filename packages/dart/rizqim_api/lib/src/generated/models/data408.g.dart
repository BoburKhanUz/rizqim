// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data408.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data408 _$Data408FromJson(Map<String, dynamic> json) => Data408(
  handoverUuid: json['handover_uuid'] as String,
  cashMovementUuid: json['cash_movement_uuid'] as String,
  balance: json['balance'] as String,
  held: json['held'] as String,
);

Map<String, dynamic> _$Data408ToJson(Data408 instance) => <String, dynamic>{
  'handover_uuid': instance.handoverUuid,
  'cash_movement_uuid': instance.cashMovementUuid,
  'balance': instance.balance,
  'held': instance.held,
};
