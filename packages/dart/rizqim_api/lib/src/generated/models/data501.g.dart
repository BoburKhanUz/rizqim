// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data501.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data501 _$Data501FromJson(Map<String, dynamic> json) => Data501(
  movement: Movement.fromJson(json['movement'] as Map<String, dynamic>),
  shift: Shift8.fromJson(json['shift'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data501ToJson(Data501 instance) => <String, dynamic>{
  'movement': instance.movement,
  'shift': instance.shift,
};
