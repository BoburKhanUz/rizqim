// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data67.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data67 _$Data67FromJson(Map<String, dynamic> json) => Data67(
  attemptsLeft: (json['attempts_left'] as num?)?.toInt(),
  waitS: (json['wait_s'] as num?)?.toInt(),
  message: json['message'] as String?,
);

Map<String, dynamic> _$Data67ToJson(Data67 instance) => <String, dynamic>{
  'attempts_left': instance.attemptsLeft,
  'wait_s': instance.waitS,
  'message': instance.message,
};
