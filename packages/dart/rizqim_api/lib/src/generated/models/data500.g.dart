// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data500.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data500 _$Data500FromJson(Map<String, dynamic> json) => Data500(
  movement: Movement.fromJson(json['movement'] as Map<String, dynamic>),
  shift: Shift8.fromJson(json['shift'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data500ToJson(Data500 instance) => <String, dynamic>{
  'movement': instance.movement,
  'shift': instance.shift,
};
