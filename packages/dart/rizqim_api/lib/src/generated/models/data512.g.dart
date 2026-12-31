// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data512.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data512 _$Data512FromJson(Map<String, dynamic> json) => Data512(
  movement: Movement.fromJson(json['movement'] as Map<String, dynamic>),
  shift: Shift11.fromJson(json['shift'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data512ToJson(Data512 instance) => <String, dynamic>{
  'movement': instance.movement,
  'shift': instance.shift,
};
