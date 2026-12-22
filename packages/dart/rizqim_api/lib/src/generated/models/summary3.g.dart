// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'summary3.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Summary3 _$Summary3FromJson(Map<String, dynamic> json) => Summary3(
  now: Now.fromJson(json['now'] as Map<String, dynamic>),
  ifValue: IfValue.fromJson(json['if'] as Map<String, dynamic>),
  affected: (json['affected'] as num).toInt(),
);

Map<String, dynamic> _$Summary3ToJson(Summary3 instance) => <String, dynamic>{
  'now': instance.now,
  'if': instance.ifValue,
  'affected': instance.affected,
};
