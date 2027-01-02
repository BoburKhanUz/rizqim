// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data446.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data446 _$Data446FromJson(Map<String, dynamic> json) => Data446(
  handoverUuid: json['handover_uuid'] as String,
  cashMovementUuid: json['cash_movement_uuid'] as String,
  balance: json['balance'] as String,
  held: json['held'] as String,
);

Map<String, dynamic> _$Data446ToJson(Data446 instance) => <String, dynamic>{
  'handover_uuid': instance.handoverUuid,
  'cash_movement_uuid': instance.cashMovementUuid,
  'balance': instance.balance,
  'held': instance.held,
};
