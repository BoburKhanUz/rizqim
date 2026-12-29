// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data494.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data494 _$Data494FromJson(Map<String, dynamic> json) => Data494(
  movement: Movement.fromJson(json['movement'] as Map<String, dynamic>),
  shift: Shift8.fromJson(json['shift'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data494ToJson(Data494 instance) => <String, dynamic>{
  'movement': instance.movement,
  'shift': instance.shift,
};
