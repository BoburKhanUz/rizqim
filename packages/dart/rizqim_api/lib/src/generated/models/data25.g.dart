// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data25.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data25 _$Data25FromJson(Map<String, dynamic> json) => Data25(
  due: json['due'] as String?,
  attemptsLeft: (json['attempts_left'] as num?)?.toInt(),
  waitS: (json['wait_s'] as num?)?.toInt(),
);

Map<String, dynamic> _$Data25ToJson(Data25 instance) => <String, dynamic>{
  'due': instance.due,
  'attempts_left': instance.attemptsLeft,
  'wait_s': instance.waitS,
};
