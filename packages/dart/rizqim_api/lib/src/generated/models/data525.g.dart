// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data525.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data525 _$Data525FromJson(Map<String, dynamic> json) => Data525(
  movement: Movement.fromJson(json['movement'] as Map<String, dynamic>),
  shift: Shift11.fromJson(json['shift'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data525ToJson(Data525 instance) => <String, dynamic>{
  'movement': instance.movement,
  'shift': instance.shift,
};
