// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data24.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data24 _$Data24FromJson(Map<String, dynamic> json) => Data24(
  due: json['due'] as String?,
  attemptsLeft: (json['attempts_left'] as num?)?.toInt(),
  waitS: (json['wait_s'] as num?)?.toInt(),
);

Map<String, dynamic> _$Data24ToJson(Data24 instance) => <String, dynamic>{
  'due': instance.due,
  'attempts_left': instance.attemptsLeft,
  'wait_s': instance.waitS,
};
