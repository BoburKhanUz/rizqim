// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data510.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data510 _$Data510FromJson(Map<String, dynamic> json) => Data510(
  movement: Movement.fromJson(json['movement'] as Map<String, dynamic>),
  shift: Shift11.fromJson(json['shift'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data510ToJson(Data510 instance) => <String, dynamic>{
  'movement': instance.movement,
  'shift': instance.shift,
};
