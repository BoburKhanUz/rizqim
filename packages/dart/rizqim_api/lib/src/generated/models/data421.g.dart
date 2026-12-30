// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data421.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data421 _$Data421FromJson(Map<String, dynamic> json) => Data421(
  handoverUuid: json['handover_uuid'] as String,
  cashMovementUuid: json['cash_movement_uuid'] as String,
  balance: json['balance'] as String,
  held: json['held'] as String,
);

Map<String, dynamic> _$Data421ToJson(Data421 instance) => <String, dynamic>{
  'handover_uuid': instance.handoverUuid,
  'cash_movement_uuid': instance.cashMovementUuid,
  'balance': instance.balance,
  'held': instance.held,
};
