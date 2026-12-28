// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data469.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data469 _$Data469FromJson(Map<String, dynamic> json) => Data469(
  movement: Movement.fromJson(json['movement'] as Map<String, dynamic>),
  shift: Shift8.fromJson(json['shift'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data469ToJson(Data469 instance) => <String, dynamic>{
  'movement': instance.movement,
  'shift': instance.shift,
};
