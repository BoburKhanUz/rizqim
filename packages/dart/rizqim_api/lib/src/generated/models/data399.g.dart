// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data399.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data399 _$Data399FromJson(Map<String, dynamic> json) => Data399(
  handoverUuid: json['handover_uuid'] as String,
  cashMovementUuid: json['cash_movement_uuid'] as String,
  balance: json['balance'] as String,
  held: json['held'] as String,
);

Map<String, dynamic> _$Data399ToJson(Data399 instance) => <String, dynamic>{
  'handover_uuid': instance.handoverUuid,
  'cash_movement_uuid': instance.cashMovementUuid,
  'balance': instance.balance,
  'held': instance.held,
};
