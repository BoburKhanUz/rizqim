// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data544.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data544 _$Data544FromJson(Map<String, dynamic> json) => Data544(
  movement: Movement.fromJson(json['movement'] as Map<String, dynamic>),
  shift: Shift11.fromJson(json['shift'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data544ToJson(Data544 instance) => <String, dynamic>{
  'movement': instance.movement,
  'shift': instance.shift,
};
