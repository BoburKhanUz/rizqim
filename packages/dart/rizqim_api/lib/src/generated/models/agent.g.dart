// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'agent.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Agent _$AgentFromJson(Map<String, dynamic> json) => Agent(
  id: (json['id'] as num).toInt(),
  name: json['name'] as String,
  area: json['area'] as String,
);

Map<String, dynamic> _$AgentToJson(Agent instance) => <String, dynamic>{
  'id': instance.id,
  'name': instance.name,
  'area': instance.area,
};
