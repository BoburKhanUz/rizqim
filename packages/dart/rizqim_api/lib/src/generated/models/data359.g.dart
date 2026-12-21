// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data359.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data359 _$Data359FromJson(Map<String, dynamic> json) => Data359(
  movement: Movement.fromJson(json['movement'] as Map<String, dynamic>),
  shift: Shift4.fromJson(json['shift'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data359ToJson(Data359 instance) => <String, dynamic>{
  'movement': instance.movement,
  'shift': instance.shift,
};
