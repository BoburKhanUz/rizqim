// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data18.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data18 _$Data18FromJson(Map<String, dynamic> json) => Data18(
  date: json['date'] as String,
  go: (json['go'] as List<dynamic>)
      .map((e) => Go.fromJson(e as Map<String, dynamic>))
      .toList(),
  doneToday: (json['done_today'] as List<dynamic>)
      .map((e) => DoneToday.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data18ToJson(Data18 instance) => <String, dynamic>{
  'date': instance.date,
  'go': instance.go,
  'done_today': instance.doneToday,
};
