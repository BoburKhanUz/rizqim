// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data470.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data470 _$Data470FromJson(Map<String, dynamic> json) => Data470(
  movement: Movement.fromJson(json['movement'] as Map<String, dynamic>),
  shift: Shift8.fromJson(json['shift'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data470ToJson(Data470 instance) => <String, dynamic>{
  'movement': instance.movement,
  'shift': instance.shift,
};
