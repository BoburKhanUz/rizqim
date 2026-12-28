// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data410.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data410 _$Data410FromJson(Map<String, dynamic> json) => Data410(
  handoverUuid: json['handover_uuid'] as String,
  cashMovementUuid: json['cash_movement_uuid'] as String,
  balance: json['balance'] as String,
  held: json['held'] as String,
);

Map<String, dynamic> _$Data410ToJson(Data410 instance) => <String, dynamic>{
  'handover_uuid': instance.handoverUuid,
  'cash_movement_uuid': instance.cashMovementUuid,
  'balance': instance.balance,
  'held': instance.held,
};
