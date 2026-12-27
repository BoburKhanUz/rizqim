// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data23.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data23 _$Data23FromJson(Map<String, dynamic> json) => Data23(
  due: json['due'] as String?,
  attemptsLeft: (json['attempts_left'] as num?)?.toInt(),
  waitS: (json['wait_s'] as num?)?.toInt(),
);

Map<String, dynamic> _$Data23ToJson(Data23 instance) => <String, dynamic>{
  'due': instance.due,
  'attempts_left': instance.attemptsLeft,
  'wait_s': instance.waitS,
};
