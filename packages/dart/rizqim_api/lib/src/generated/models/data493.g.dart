// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data493.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data493 _$Data493FromJson(Map<String, dynamic> json) => Data493(
  movement: Movement.fromJson(json['movement'] as Map<String, dynamic>),
  shift: Shift8.fromJson(json['shift'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data493ToJson(Data493 instance) => <String, dynamic>{
  'movement': instance.movement,
  'shift': instance.shift,
};
