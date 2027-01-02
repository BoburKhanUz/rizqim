// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data26.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data26 _$Data26FromJson(Map<String, dynamic> json) => Data26(
  due: json['due'] as String?,
  attemptsLeft: (json['attempts_left'] as num?)?.toInt(),
  waitS: (json['wait_s'] as num?)?.toInt(),
);

Map<String, dynamic> _$Data26ToJson(Data26 instance) => <String, dynamic>{
  'due': instance.due,
  'attempts_left': instance.attemptsLeft,
  'wait_s': instance.waitS,
};
