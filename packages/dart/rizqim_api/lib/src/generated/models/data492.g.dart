// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data492.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data492 _$Data492FromJson(Map<String, dynamic> json) => Data492(
  movement: Movement.fromJson(json['movement'] as Map<String, dynamic>),
  shift: Shift8.fromJson(json['shift'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data492ToJson(Data492 instance) => <String, dynamic>{
  'movement': instance.movement,
  'shift': instance.shift,
};
