// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data479.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data479 _$Data479FromJson(Map<String, dynamic> json) => Data479(
  movement: Movement.fromJson(json['movement'] as Map<String, dynamic>),
  shift: Shift8.fromJson(json['shift'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data479ToJson(Data479 instance) => <String, dynamic>{
  'movement': instance.movement,
  'shift': instance.shift,
};
