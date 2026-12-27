// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data420.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data420 _$Data420FromJson(Map<String, dynamic> json) => Data420(
  movement: Movement.fromJson(json['movement'] as Map<String, dynamic>),
  shift: Shift4.fromJson(json['shift'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data420ToJson(Data420 instance) => <String, dynamic>{
  'movement': instance.movement,
  'shift': instance.shift,
};
