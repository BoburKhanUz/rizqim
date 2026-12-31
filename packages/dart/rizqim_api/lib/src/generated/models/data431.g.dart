// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data431.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data431 _$Data431FromJson(Map<String, dynamic> json) => Data431(
  handoverUuid: json['handover_uuid'] as String,
  cashMovementUuid: json['cash_movement_uuid'] as String,
  balance: json['balance'] as String,
  held: json['held'] as String,
);

Map<String, dynamic> _$Data431ToJson(Data431 instance) => <String, dynamic>{
  'handover_uuid': instance.handoverUuid,
  'cash_movement_uuid': instance.cashMovementUuid,
  'balance': instance.balance,
  'held': instance.held,
};
