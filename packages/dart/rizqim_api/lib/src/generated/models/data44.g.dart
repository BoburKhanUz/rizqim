// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data44.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data44 _$Data44FromJson(Map<String, dynamic> json) => Data44(
  due: json['due'] as String?,
  attemptsLeft: (json['attempts_left'] as num?)?.toInt(),
  waitS: (json['wait_s'] as num?)?.toInt(),
);

Map<String, dynamic> _$Data44ToJson(Data44 instance) => <String, dynamic>{
  'due': instance.due,
  'attempts_left': instance.attemptsLeft,
  'wait_s': instance.waitS,
};
