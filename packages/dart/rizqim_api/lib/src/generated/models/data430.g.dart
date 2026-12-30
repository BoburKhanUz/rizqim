// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data430.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data430 _$Data430FromJson(Map<String, dynamic> json) => Data430(
  handoverUuid: json['handover_uuid'] as String,
  cashMovementUuid: json['cash_movement_uuid'] as String,
  balance: json['balance'] as String,
  held: json['held'] as String,
);

Map<String, dynamic> _$Data430ToJson(Data430 instance) => <String, dynamic>{
  'handover_uuid': instance.handoverUuid,
  'cash_movement_uuid': instance.cashMovementUuid,
  'balance': instance.balance,
  'held': instance.held,
};
