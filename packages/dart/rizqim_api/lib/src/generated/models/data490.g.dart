// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data490.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data490 _$Data490FromJson(Map<String, dynamic> json) => Data490(
  movement: Movement.fromJson(json['movement'] as Map<String, dynamic>),
  shift: Shift8.fromJson(json['shift'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data490ToJson(Data490 instance) => <String, dynamic>{
  'movement': instance.movement,
  'shift': instance.shift,
};
