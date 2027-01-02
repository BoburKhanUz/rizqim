// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'go.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Go _$GoFromJson(Map<String, dynamic> json) => Go(
  place: Place.fromJson(json['place'] as Map<String, dynamic>),
  why: AgentTodayWhy.fromJson(json['why'] as String),
  dueOn: json['due_on'] as String?,
);

Map<String, dynamic> _$GoToJson(Go instance) => <String, dynamic>{
  'place': instance.place,
  'why': instance.why,
  'due_on': instance.dueOn,
};
