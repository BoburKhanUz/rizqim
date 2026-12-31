// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data444.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data444 _$Data444FromJson(Map<String, dynamic> json) => Data444(
  handoverUuid: json['handover_uuid'] as String,
  cashMovementUuid: json['cash_movement_uuid'] as String,
  balance: json['balance'] as String,
);

Map<String, dynamic> _$Data444ToJson(Data444 instance) => <String, dynamic>{
  'handover_uuid': instance.handoverUuid,
  'cash_movement_uuid': instance.cashMovementUuid,
  'balance': instance.balance,
};
