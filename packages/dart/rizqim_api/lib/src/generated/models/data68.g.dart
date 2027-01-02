// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data68.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data68 _$Data68FromJson(Map<String, dynamic> json) => Data68(
  attemptsLeft: (json['attempts_left'] as num?)?.toInt(),
  waitS: (json['wait_s'] as num?)?.toInt(),
  message: json['message'] as String?,
);

Map<String, dynamic> _$Data68ToJson(Data68 instance) => <String, dynamic>{
  'attempts_left': instance.attemptsLeft,
  'wait_s': instance.waitS,
  'message': instance.message,
};
