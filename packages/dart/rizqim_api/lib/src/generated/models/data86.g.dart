// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data86.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data86 _$Data86FromJson(Map<String, dynamic> json) => Data86(
  attemptsLeft: (json['attempts_left'] as num?)?.toInt(),
  waitS: (json['wait_s'] as num?)?.toInt(),
  message: json['message'] as String?,
);

Map<String, dynamic> _$Data86ToJson(Data86 instance) => <String, dynamic>{
  'attempts_left': instance.attemptsLeft,
  'wait_s': instance.waitS,
  'message': instance.message,
};
