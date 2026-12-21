// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'steps.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Steps _$StepsFromJson(Map<String, dynamic> json) => Steps(
  step: FunnelStep.fromJson(json['step'] as String),
  sessions: (json['sessions'] as num).toInt(),
  ofPrevious: json['of_previous'] as String?,
  ofFirst: json['of_first'] as String?,
);

Map<String, dynamic> _$StepsToJson(Steps instance) => <String, dynamic>{
  'step': instance.step,
  'sessions': instance.sessions,
  'of_previous': instance.ofPrevious,
  'of_first': instance.ofFirst,
};
