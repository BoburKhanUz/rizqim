// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data432.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data432 _$Data432FromJson(Map<String, dynamic> json) => Data432(
  movement: Movement.fromJson(json['movement'] as Map<String, dynamic>),
  shift: Shift4.fromJson(json['shift'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data432ToJson(Data432 instance) => <String, dynamic>{
  'movement': instance.movement,
  'shift': instance.shift,
};
