// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'alarm.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Alarm _$AlarmFromJson(Map<String, dynamic> json) =>
    Alarm(done: json['done'] as bool, staffName: json['staff_name'] as String?);

Map<String, dynamic> _$AlarmToJson(Alarm instance) => <String, dynamic>{
  'done': instance.done,
  'staff_name': instance.staffName,
};
