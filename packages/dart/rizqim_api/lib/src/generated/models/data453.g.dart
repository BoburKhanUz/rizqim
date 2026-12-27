// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data453.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data453 _$Data453FromJson(Map<String, dynamic> json) => Data453(
  movement: Movement.fromJson(json['movement'] as Map<String, dynamic>),
  shift: Shift8.fromJson(json['shift'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data453ToJson(Data453 instance) => <String, dynamic>{
  'movement': instance.movement,
  'shift': instance.shift,
};
