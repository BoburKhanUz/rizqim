// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data518.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data518 _$Data518FromJson(Map<String, dynamic> json) => Data518(
  movement: Movement.fromJson(json['movement'] as Map<String, dynamic>),
  shift: Shift11.fromJson(json['shift'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data518ToJson(Data518 instance) => <String, dynamic>{
  'movement': instance.movement,
  'shift': instance.shift,
};
