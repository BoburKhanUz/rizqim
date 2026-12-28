// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data480.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data480 _$Data480FromJson(Map<String, dynamic> json) => Data480(
  movement: Movement.fromJson(json['movement'] as Map<String, dynamic>),
  shift: Shift8.fromJson(json['shift'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data480ToJson(Data480 instance) => <String, dynamic>{
  'movement': instance.movement,
  'shift': instance.shift,
};
