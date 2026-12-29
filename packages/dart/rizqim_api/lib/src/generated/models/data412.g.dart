// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data412.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data412 _$Data412FromJson(Map<String, dynamic> json) => Data412(
  handoverUuid: json['handover_uuid'] as String,
  cashMovementUuid: json['cash_movement_uuid'] as String,
  balance: json['balance'] as String,
);

Map<String, dynamic> _$Data412ToJson(Data412 instance) => <String, dynamic>{
  'handover_uuid': instance.handoverUuid,
  'cash_movement_uuid': instance.cashMovementUuid,
  'balance': instance.balance,
};
