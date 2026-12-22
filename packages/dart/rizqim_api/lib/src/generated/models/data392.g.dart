// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data392.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data392 _$Data392FromJson(Map<String, dynamic> json) => Data392(
  movement: Movement.fromJson(json['movement'] as Map<String, dynamic>),
  shift: Shift4.fromJson(json['shift'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data392ToJson(Data392 instance) => <String, dynamic>{
  'movement': instance.movement,
  'shift': instance.shift,
};
