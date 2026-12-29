// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data477.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data477 _$Data477FromJson(Map<String, dynamic> json) => Data477(
  movement: Movement.fromJson(json['movement'] as Map<String, dynamic>),
  shift: Shift8.fromJson(json['shift'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data477ToJson(Data477 instance) => <String, dynamic>{
  'movement': instance.movement,
  'shift': instance.shift,
};
