// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data511.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data511 _$Data511FromJson(Map<String, dynamic> json) => Data511(
  movement: Movement.fromJson(json['movement'] as Map<String, dynamic>),
  shift: Shift11.fromJson(json['shift'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data511ToJson(Data511 instance) => <String, dynamic>{
  'movement': instance.movement,
  'shift': instance.shift,
};
